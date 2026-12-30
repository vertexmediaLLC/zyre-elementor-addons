"use strict";

(function ($) {
  "use strict";

  window.zyreGetTranslated = function (stringKey, templateArgs) {
    return elementorCommon.translate(
      stringKey,
      null,
      templateArgs,
      ZyreAddonsEditor.i18n,
    );
  };

  /**
   * Add promotion widgets
   */
  elementor.hooks.addFilter("panel/elements/regionViews", function (panel) {
    if (
      ZyreAddonsEditor.hasPro ||
      ZyreAddonsEditor.promotion_widgets.length <= 0
    ) {
      return panel;
    }

    var ZyreElementView,
      zyreCategoryIndex,
      zyreElementsView = panel.elements.view,
      zyreCategoriesView = panel.categories.view,
      zyreElementsCollection = panel.elements.options.collection,
      zyreCategoriesCollection = panel.categories.options.collection,
      zyreProWidgets = [];

    _.each(ZyreAddonsEditor.promotion_widgets, function (widget, name) {
      zyreElementsCollection.add({
        name: "zyre-" + name,
        title: widget.title,
        icon: widget.icon,
        categories: ["zyre-elements-pro"],
        editable: false,
      });
    });

    zyreElementsCollection.each(function (widget) {
      "zyre-elements-pro" === widget.get("categories")[0] &&
        zyreProWidgets.push(widget);
    });

    zyreCategoryIndex = zyreCategoriesCollection.findIndex({
      name: "zyreladdons_category",
    });

    zyreCategoryIndex &&
      zyreCategoriesCollection.add(
        {
          name: "zyreladdons_pro_category",
          title: "Zyre Addons Pro",
          icon: "eicon-lock",
          defaultActive: false,
          sort: true,
          hideIfEmpty: true,
          items: zyreProWidgets,
          promotion: false,
        },
        {
          at: zyreCategoryIndex + 1,
        },
      );

    ZyreElementView = {
      className: function className() {
        var className = "elementor-element-wrapper";
        if (!this.isEditable()) {
          className += " elementor-element--promotion";
        }
        if (!this.isEditable() && this.isZyreWidget()) {
          className += " zyre-element--promotion";
        }

        return className;
      },

      isZyreWidget: function () {
        return 0 === this.model.get("name").indexOf("zyre-");
      },

      onMouseDown: function () {
        if (!this.isZyreWidget()) {
          this.constructor.__super__.onMouseDown.call(this);
          return;
        }

        elementor.promotion.showDialog({
          title: zyreGetTranslated("promotionDialogTitle", [
            this.model.get("title"),
          ]),
          content: zyreGetTranslated("promotionDialogMessage", [
            this.model.get("title"),
          ]),
          targetElement: this.el,
          position: {
            blockStart: "-7",
          },
          actionButton: {
            url: "#",
            text: ZyreAddonsEditor.i18n.promotionDialogBtnText,
            classes: ["elementor-button", "zyre-btn--promotion", "go-pro"],
          },
        });
      },
    };

    panel.elements.view = zyreElementsView.extend({
      childView: zyreElementsView.prototype.childView.extend(ZyreElementView),
    });

    panel.categories.view = zyreCategoriesView.extend({
      childView: zyreCategoriesView.prototype.childView.extend({
        childView:
          zyreCategoriesView.prototype.childView.prototype.childView.extend(
            ZyreElementView,
          ),
      }),
    });

    return panel;
  });

  /**
   * Remove 'Zy ' prefix from getSocialNetworkNameFromIcon() if it exists
   */
  elementor.hooks.addFilter(
    "elementor/social_icons/network_name",
    function (social, iconsControl, fallbackControl, toUpperCase, withIcon) {
      return social.replace(/^Zy /, "");
    },
  );

  /**
   * Do something when section activated
   */
  elementor.channels.editor.on(
    "section:activated",
    function (sectionName, editor) {
      var editedElement = editor.getOption("editedElementView");
      if ("zyre-flipbox" !== editedElement.model.get("widgetType")) {
        return;
      }

      var isSideBSection =
        -1 !==
        [
          "section_back_content",
          "section_back_style",
          "section_back_btn_style",
          "section_back_btn_icon_style",
        ].indexOf(sectionName);
      editedElement.$el.toggleClass("zyre-flipbox--flipped", isSideBSection);
      var $backLayer = editedElement.$el.find(".zyre-flipbox-back");
      if (isSideBSection) {
        $backLayer.css("transition", "none");
      }
      if (!isSideBSection) {
        setTimeout(function () {
          $backLayer.css("transition", "");
        }, 10);
      }
    },
  );

  /**
   * Sortable Select2
   *
   * Opt-in drag sorting of selected chips in multiple Select2 controls:
   * Controls_Manager::SELECT2 with 'zyreladdons_sortable' => true,
   * or zyreladdons_select2 with 'sortable' => true.
   * Relies on jquery-ui-sortable, which the Elementor editor already loads.
   */
  var zyreSortableChip =
    "li.select2-selection__choice:not(.select2-selection__e-plus-button)";

  function zyreIsSortableSelect2(model) {
    if (!model || !model.get("multiple")) {
      return false;
    }

    var type = model.get("type");

    return (
      ("select2" === type && !!model.get("zyreladdons_sortable")) ||
      ("zyreladdons_select2" === type && !!model.get("sortable"))
    );
  }

  // Dynamic Select2 IDs carry a leading space that rendered options may drop.
  function zyreNormalizeSelectValue(value) {
    return $.trim(String(value));
  }

  // Keep the saved order; items that are not saved yet go last.
  function zyreSortSelectItems(items, saved, getValue) {
    var order = _.map(_.isArray(saved) ? saved : [], zyreNormalizeSelectValue);

    return _.sortBy(items, function (item, index) {
      var position = order.indexOf(zyreNormalizeSelectValue(getValue(item)));
      return -1 === position ? order.length + index : position;
    });
  }

  function zyreGetChipValue(chip) {
    var data;

    if ($.fn.select2 && $.fn.select2.amd) {
      var utils = $.fn.select2.amd.require("select2/utils");
      if (utils && utils.GetData) {
        data = utils.GetData(chip, "data");
      }
    }

    data = data || $(chip).data("data");

    if (!data || "undefined" === typeof data.id) {
      return null;
    }

    return String(data.element ? data.element.value : data.id);
  }

  /**
   * jQuery UI chooses the drop side from the last mouse movement, which
   * often cannot reach the final slot with chips of different widths.
   * Move the placeholder into the slot of the chip under the pointer.
   */
  function zyreUseChipDropTarget($list) {
    var sortable = $list.data("ui-sortable");
    var isRTL = "rtl" === $list.closest(".select2-container").attr("dir");
    var pointer;
    var locked = null;

    if (!sortable || !sortable._mouseDrag || !sortable._rearrange) {
      return;
    }

    sortable._mouseDrag = function (event) {
      pointer = event;
      return $.ui.sortable.prototype._mouseDrag.apply(this, arguments);
    };

    // Wait until the pointer leaves the chip that was just swapped.
    sortable._rearrange = function (event, item) {
      locked = item ? item.item[0] : null;
      return $.ui.sortable.prototype._rearrange.apply(this, arguments);
    };

    sortable._intersectsWithPointer = function (item) {
      var chip = item.item[0];
      var x = pointer.clientX;
      var y = pointer.clientY;
      var rect = chip.getBoundingClientRect();
      var inRow = y >= rect.top - 3 && y <= rect.bottom + 3;
      var inside = inRow && x >= rect.left && x <= rect.right;
      // 4 = Node.DOCUMENT_POSITION_FOLLOWING.
      var after = !!(this.placeholder[0].compareDocumentPosition(chip) & 4);

      if (locked === chip) {
        if (!inside) {
          locked = null;
        }
        return false;
      }

      // Allow dropping in the empty space beside the first or last chip.
      if (!inside && inRow) {
        var selector = zyreSortableChip + ", .ui-sortable-placeholder";
        if (after) {
          inside = (isRTL ? x < rect.left : x > rect.right) &&
            !$(chip).nextAll(selector).not(this.currentItem).length;
        } else {
          inside = (isRTL ? x > rect.right : x < rect.left) &&
            !$(chip).prevAll(selector).not(this.currentItem).length;
        }
      }

      if (!inside) {
        return false;
      }

      return after ? 2 : 1;
    };

    $list.on("sortstart", function () {
      locked = null;
    });
  }

  var ZyreSortableBehavior;

  if (window.Marionette && window.Marionette.Behavior) {
    ZyreSortableBehavior = Marionette.Behavior.extend({
      initialize: function () {
        var view = this.view;
        var getInputValue = view.getInputValue;
        var applySavedValue = view.applySavedValue;
        var self = this;

        // Per-instance only. Select2 reads a <select> in DOM order, so put
        // the values back in the saved order before Elementor stores them.
        view.getInputValue = function () {
          var value = getInputValue.apply(this, arguments);

          return _.isArray(value)
            ? zyreSortSelectItems(value, this.getControlValue(), _.identity)
            : value;
        };

        // Optional marker for controls whose saved pages must keep their old
        // output order until the user edits the selection in the editor.
        var marker = view.options.model.get("zyreladdons_sorted_marker");
        if (marker) {
          var setValue = view.setValue;

          view.setValue = function (value) {
            if (self.zyreApplying || this.container.settings.get(marker)) {
              return setValue.apply(this, arguments);
            }

            // One command, so a single undo reverts both settings.
            var settings = {};
            settings[this.model.get("name")] = value;
            settings[marker] = "yes";

            $e.run("document/elements/settings", {
              container: this.options.container,
              settings: settings,
            });
            this.triggerMethod("settings:change");
          };
        }

        // Runs on every render and on external changes (undo, presets).
        view.applySavedValue = function () {
          self.zyreApplying = true;
          try {
            applySavedValue.apply(this, arguments);
          } finally {
            self.zyreApplying = false;
          }

          var select2 = this.ui.select.data("select2");

          if (select2 !== self.zyreSelect2) {
            self.bindSortable(select2);
          } else if (this.zyreSortableList) {
            // zyreladdons_select2 skips refreshing chips on external changes.
            if ("zyreladdons_select2" === this.model.get("type")) {
              this.ui.select.triggerHandler("change.select2");
            }
            self.sync();
          }
        };
      },
      getChips: function () {
        return this.view.zyreSortableList.children(zyreSortableChip);
      },
      sync: function () {
        var view = this.view;
        var $list = view.zyreSortableList;

        if (!$list) {
          return;
        }

        var chips = this.getChips().get();
        var sorted = zyreSortSelectItems(
          chips,
          view.getControlValue(),
          zyreGetChipValue,
        );

        // Move chips in place so Elementor's "+" button stays untouched.
        var moved = _.some(chips, function (chip, index) {
          return chip !== sorted[index];
        });
        if (moved) {
          var anchor = chips[chips.length - 1].nextSibling;
          _.each(sorted, function (chip) {
            $list[0].insertBefore(chip, anchor);
          });
        }

        var canSort = chips.length >= 2;
        view.$el.toggleClass("zyre-select2-sortable", canSort);
        $list.sortable("option", "disabled", !canSort);
      },
      bindSortable: function (select2) {
        var self = this;
        var view = this.view;
        var $select = view.ui.select;

        self.zyreSelect2 = select2;
        view.zyreSortableList = null;

        if (!select2 || !select2.$container) {
          return;
        }

        var $list = select2.$container.find(".select2-selection__rendered");

        if (!$list.length) {
          return;
        }

        view.zyreSortableList = $list;

        $list.sortable({
          containment: "parent",
          items: "> " + zyreSortableChip,
          cancel: ".select2-selection__choice__remove",
          tolerance: "pointer",
          distance: 3,
          disabled: true,
          update: function () {
            var values = self
              .getChips()
              .map(function () {
                return zyreGetChipValue(this);
              })
              .get();
            var selected = $select.val() || [];

            if (
              values.length !== selected.length ||
              _.difference(values, selected).length
            ) {
              self.sync();
              return;
            }

            view.setValue(values);
          },
        });

        zyreUseChipDropTarget($list);

        select2.on("selection:update", function () {
          self.sync();
        });

        this.sync();
      },
      onBeforeDestroy: function () {
        var $list = this.view.zyreSortableList;

        this.view.zyreSortableList = null;

        if ($list && $list.data("ui-sortable")) {
          $list.sortable("destroy");
        }
      },
    });

    elementor.hooks.addFilter(
      "controls/base/behaviors",
      function (behaviors, view) {
        if (
          $.fn.sortable &&
          view &&
          view.options &&
          zyreIsSortableSelect2(view.options.model)
        ) {
          behaviors.zyreSortable = { behaviorClass: ZyreSortableBehavior };
        }

        return behaviors;
      },
    );
  }

  /**
   * Select2 Control
   *
   * Ajax Request to: zyreladdons_process_dynamic_select
   */
  var ZyreSelect2 = elementor.modules.controls.BaseData.extend({
    getSelect2Placeholder: function () {
      return (
        this.ui.select.children('option:first[value=""]').text() ||
        this.model.get("placeholder")
      );
    },
    getDependencyArgs: function getDependencyArgs() {
      var self = this,
        args = self.model.get("dynamic_params");
      if (!_.isObject(args)) {
        args = {};
      }
      if (args.control_dependency && _.isObject(args.control_dependency)) {
        _.each(args.control_dependency, function (prop, key) {
          args[key] = self.container.settings.get(prop);
        });
      }
      return args;
    },
    getControlDependency: function (postTypes, callback) {
      var self = this;

      $.ajax({
        url: ajaxurl,
        type: "POST",
        data: {
          nonce: ZyreAddonsEditor.editor_nonce,
          action: "zyreladdons_process_el_dynamic_select",
          post_types: postTypes,
        },
        success: function (response) {
          if (!response.success) return;

          var taxonomies = response.data;
          if (!taxonomies || !taxonomies.length) return;

          var params = self.model.get("dynamic_params") || {};
          params.term_taxonomy = taxonomies;

          // callback execute
          if (typeof callback === "function") {
            callback(params);
          }
        },
        error: function () {
          self.$el.find(".elementor-control-spinner").remove();
        },
      });
    },
    isDynamicSelect: function () {
      return !_.isEmpty(this.model.get("dynamic_params"));
    },
    getSelect2DefaultOptions: function () {
      var _this = this;
      var options = {
        allowClear: true,
        placeholder: this.getSelect2Placeholder(),
        dir: elementorCommon.config.isRTL ? "rtl" : "ltr",
      };

      // Static option lists (no dynamic_params) use the rendered <option>s.
      if (!this.isDynamicSelect()) {
        return options;
      }

      options.minimumInputLength = 1;
      options.ajax = {
        url: ajaxurl,
        dataType: "json",
        method: "POST",
        delay: 250,
        data: function data(params) {
          var defaults = {
            nonce: ZyreAddonsEditor.editor_nonce,
            action: "zyreladdons_process_dynamic_select",
            object_type: "post",
            query_term: params.term,
          };
          return $.extend(
            defaults,
            _this.model.get("dynamic_params"),
            _this.getDependencyArgs(),
          );
        },
        processResults: function (response) {
          if (!response.success || response.data.length === 0) {
            return {
              results: [
                {
                  id: -1,
                  text: ZyreAddonsEditor.i18n.NoResultsMessage,
                  disabled: true,
                },
              ],
            };
          }
          var data = [];
          _.each(response.data, function (title, id) {
            data.push({
              id: id,
              text: title,
            });
          });
          return {
            results: data,
          };
        },
        cache: true,
      };

      return options;
    },
    getSelect2Options: function () {
      return $.extend(
        this.getSelect2DefaultOptions(),
        this.model.get("select2options"),
      );
    },
    addLoadingSpinner: function () {
      this.$el
        .find(".elementor-control-title")
        .after(
          '<span class="elementor-control-spinner">&nbsp;<i class="eicon-spinner eicon-animation-spin"></i>&nbsp;</span>',
        );
    },
    onBeforeRender: function () {
      if (this.isRendered) {
        return;
      }

      var _this = this;
      var savedValues = this.getControlValue();
      var dynamicParams = this.model.get("dynamic_params") || {};

      if (!this.isDynamicSelect()) {
        return;
      }

      // if has dependency then wait
      if (dynamicParams.select2_dependency) {
        var dependencyValue = dynamicParams.select2_dependency;
        var postTypes = this.container.settings.get(dependencyValue) || [];
        if (!_.isArray(postTypes)) {
          postTypes = postTypes ? [postTypes] : [];
        }
        var settings = this.container.settings;

        settings.on(`change:${dependencyValue}`, function (e) {
          var savedValues = _this.getControlValue();
          var postTypes = settings.get(dependencyValue);
          if (!_.isArray(postTypes)) {
            postTypes = postTypes ? [postTypes] : [];
          }

          // If select2_dependency is select type, clear value when dependency changed to prevent confusion
          var controlView = _this.container.controls[dependencyValue];
          if (controlView.type && controlView.type === "select") {
            _this.ui.select.val(null).trigger("change");
          }

          _this.getControlDependency(postTypes, function (params) {
            // update first
            var oldParams = _this.model.get("dynamic_params") || {};
            _this.model.set("dynamic_params", _.extend({}, oldParams, params));

            // AJAX call
            _this.loadSavedValues(savedValues);
          });

          return; // STOP normal flow
        });

        if (postTypes.length) {
          this.getControlDependency(postTypes, function (params) {
            // update first
            var oldParams = _this.model.get("dynamic_params") || {};
            _this.model.set("dynamic_params", _.extend({}, oldParams, params));

            // AJAX call
            _this.loadSavedValues(savedValues);
          });

          return; // STOP normal flow
        }
      }

      // normal flow
      this.loadSavedValues(savedValues);
    },
    loadSavedValues: function (savedValues) {
      var _this = this;

      if (_.isEmpty(savedValues)) {
        return;
      }

      if (!_.isArray(savedValues)) {
        savedValues = [savedValues];
      }

      var defaults = {
        nonce: ZyreAddonsEditor.editor_nonce,
        action: "zyreladdons_process_dynamic_select",
        object_type: "post",
        saved_values: savedValues,
      };
      $.ajax({
        url: ajaxurl,
        type: "POST",
        data: $.extend(
          defaults,
          _this.model.get("dynamic_params"),
          _this.getDependencyArgs(),
        ),
        beforeSend: _this.addLoadingSpinner.bind(this),
        success: function success(response) {
          if (response.success && response.data.length !== 0) {
            // Prefix an extra space to maintain order and backward compatibility
            var ids = (ids = _.keys(response.data).map(function (id) {
              return " " + $.trim(id);
            }));
            if (zyreIsSortableSelect2(_this.model)) {
              ids = zyreSortSelectItems(ids, savedValues, _.identity);
            }
            _this.container.settings.set(_this.model.get("name"), ids);
            _this.model.set("options", response.data);
            _this.render();
          }
        },
        complete: function () {
          _this.$el.find(".elementor-control-spinner").remove();
        },
      });
    },
    applySavedValue: function () {
      elementor.modules.controls.BaseData.prototype.applySavedValue.apply(
        this,
        arguments,
      );

      var select2Instance = this.ui.select.data("select2");

      if (!select2Instance) {
        var self = this;
        var dynamicParams = this.model.get("dynamic_params") || {};
        var savedValues = this.getControlValue();

        // check if select2_dependency exists
        if (dynamicParams.select2_dependency) {
          var dependencyValue = dynamicParams.select2_dependency;
          // override dynamic_params based on select2_dependency
          var postTypes = this.container.settings.get(dependencyValue) || [];
          if (!_.isArray(postTypes)) {
            postTypes = postTypes ? [postTypes] : [];
          }
          if (postTypes.length) {
            this.getControlDependency(postTypes, function (params) {
              // only update taxonomy
              var oldParams = self.model.get("dynamic_params") || {};
              self.model.set("dynamic_params", _.extend({}, oldParams, params));

              // DO NOT clear if saved values exist
              if (_.isEmpty(savedValues)) {
                self.container.settings.set(self.model.get("name"), []);
                self.ui.select.val(null).trigger("change");
              }
            });
          }
        }
        // Now set select2 options
        this.ui.select.select2(this.getSelect2Options());
      } else {
        // this.ui.select.trigger("change");
      }
    },
    onBeforeDestroy: function () {
      // We always destroy the select2 instance because there are cases where the DOM element's data cache
      // itself has been destroyed but the select2 instance on it still exists
      this.ui.select.select2("destroy");
      this.$el.remove();
    },
  });
  elementor.addControlView("zyreladdons_select2", ZyreSelect2);

  /**
   * Elementor editor CSS skips global colors on repeater items.
   * Paint Skill Bar item colors in the preview as soon as they change.
   */
  var zyreSkillBarPreviewBound = false;

  function zyreSafeSkillColor(value) {
    value = value ? String(value).trim() : "";
    if (
      /^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6}|[A-Fa-f0-9]{8})$/.test(value) ||
      /^(rgb|rgba|hsl|hsla)\(\s*[0-9.%\s,\/]+\)$/.test(value)
    ) {
      return value;
    }
    return "";
  }

  function zyreSkillItemColor(skill, key, globals) {
    var globalKey = "";
    var match;
    var value;

    if (!skill || skill.customize !== "yes") {
      return "";
    }

    value = zyreSafeSkillColor(skill[key]);
    if (value) {
      return value;
    }

    if (skill.__globals__ && skill.__globals__[key]) {
      globalKey = skill.__globals__[key];
    } else if (globals && globals[key]) {
      globalKey = globals[key];
    }

    match = String(globalKey).match(/^globals\/colors\?id=([A-Za-z0-9_-]+)$/);
    if (match) {
      return "var(--e-global-color-" + match[1] + ")";
    }

    return "";
  }

  function zyrePaintSkillBar(container) {
    var previewDoc =
      elementor.$previewContents && elementor.$previewContents[0];
    var widgetEl;
    var children;

    if (!container || !previewDoc) {
      return;
    }

    widgetEl = previewDoc.querySelector(
      ".elementor-element-" + container.id,
    );
    if (!widgetEl) {
      return;
    }

    children = container.children || [];
    children.forEach(function (child) {
      var skill = child.settings ? child.settings.toJSON() : null;
      var globals = child.globals ? child.globals.toJSON() : {};
      var item;
      var title;
      var fill;
      var bg;

      if (!skill || !skill._id) {
        return;
      }

      item = widgetEl.querySelector(
        ".elementor-repeater-item-" + skill._id,
      );
      if (!item) {
        return;
      }

      title = item.querySelector(".zyre-progress-title");
      fill = item.querySelector(".zyre-progress-fill");
      bg = item.querySelector(".zyre-progress-bg");

      if (title) {
        title.style.color = zyreSkillItemColor(skill, "color", globals);
      }
      if (fill) {
        fill.style.backgroundColor = zyreSkillItemColor(
          skill,
          "level_color",
          globals,
        );
      }
      if (bg) {
        bg.style.backgroundColor = zyreSkillItemColor(
          skill,
          "base_color",
          globals,
        );
      }
    });
  }

  function zyreSkillBarFromContainer(container) {
    if (container && container.lookup) {
      container = container.lookup();
    }

    while (container && container.type && container.type !== "widget") {
      container = container.parent;
    }

    if (
      !container ||
      !container.model ||
      container.model.get("widgetType") !== "zyre-skill-bar"
    ) {
      return null;
    }

    return container;
  }

  function zyreSkillBarContainerFromControl(controlView) {
    return zyreSkillBarFromContainer(controlView && controlView.container);
  }

  function zyrePaintSkillBarSoon(container) {
    zyrePaintSkillBar(container);
    window.requestAnimationFrame(function () {
      zyrePaintSkillBar(container);
    });
    window.setTimeout(function () {
      zyrePaintSkillBar(container);
    }, 60);
  }

  function zyreWatchSkillBar(container) {
    var paint = function () {
      zyrePaintSkillBar(container);
    };

    if (!container) {
      return;
    }

    paint();
    container.settings.off("change.zyreSkillBar");
    container.settings.on("change.zyreSkillBar", paint);

    (container.children || []).forEach(function (child) {
      if (child.settings) {
        child.settings.off("change.zyreSkillBar");
        child.settings.on("change.zyreSkillBar", paint);
      }
      if (child.globals) {
        child.globals.off("change.zyreSkillBar");
        child.globals.on("change.zyreSkillBar", paint);
      }
    });
  }

  function zyreBindSkillBarPreview() {
    var previewWindow =
      elementor.$preview &&
      elementor.$preview[0] &&
      elementor.$preview[0].contentWindow;

    if (
      zyreSkillBarPreviewBound ||
      !previewWindow ||
      !previewWindow.elementorFrontend
    ) {
      return;
    }

    zyreSkillBarPreviewBound = true;

    previewWindow.elementorFrontend.hooks.addAction(
      "frontend/element_ready/zyre-skill-bar.default",
      function ($scope) {
        zyreWatchSkillBar(elementor.getContainer($scope.data("id")));
      },
    );

  }

  elementor.channels.editor.on("change", function (controlView) {
    var container = zyreSkillBarContainerFromControl(controlView);
    if (container) {
      zyrePaintSkillBar(container);
    }
  });

  if (window.$e && $e.commands) {
    $e.commands.on("run:after", function (component, command, args) {
      var containers;
      var seen = {};

      if (!command || 0 !== command.indexOf("document/globals/")) {
        return;
      }

      containers = (args && args.containers) || (args && args.container ? [args.container] : []);
      containers.forEach(function (item) {
        var container = zyreSkillBarFromContainer(item);
        if (container && !seen[container.id]) {
          seen[container.id] = true;
          zyrePaintSkillBarSoon(container);
        }
      });
    });
  }

  elementor.on("preview:loaded", function () {
    zyreSkillBarPreviewBound = false;
    zyreBindSkillBarPreview();
  });

  if (elementor.$preview) {
    zyreBindSkillBarPreview();
  }
})(jQuery);
