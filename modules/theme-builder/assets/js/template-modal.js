"use strict";

function _sliceIterable(r, e) {
  return (
    _checkIfArray(r) ||
    _iterableToLimitedArray(r, e) ||
    _handleUnsupportedIterable(r, e) ||
    _throwNonIterableError()
  );
}

function _throwNonIterableError() {
  throw new TypeError(
    "Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method.",
  );
}

function _handleUnsupportedIterable(r, a) {
  if (r) {
    if ("string" == typeof r) return _convertArrayLike(r, a);
    var t = {}.toString.call(r).slice(8, -1);
    return (
      "Object" === t && r.constructor && (t = r.constructor.name),
      "Map" === t || "Set" === t
        ? Array.from(r)
        : "Arguments" === t ||
            /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(t)
          ? _convertArrayLike(r, a)
          : void 0
    );
  }
}

function _convertArrayLike(r, a) {
  (null == a || a > r.length) && (a = r.length);
  for (var e = 0, n = Array(a); e < a; e++) n[e] = r[e];
  return n;
}

function _iterableToLimitedArray(r, l) {
  var t =
    null == r
      ? null
      : ("undefined" != typeof Symbol && r[Symbol.iterator]) || r["@@iterator"];
  if (null != t) {
    var e,
      n,
      i,
      u,
      a = [],
      f = !0,
      o = !1;
    try {
      if (((i = (t = t.call(r)).next), 0 === l)) {
        if (Object(t) !== t) return;
        f = !1;
      } else
        for (
          ;
          !(f = (e = i.call(t)).done) && (a.push(e.value), a.length !== l);
          f = !0
        );
    } catch (r) {
      ((o = !0), (n = r));
    } finally {
      try {
        if (!f && null != t["return"] && ((u = t["return"]()), Object(u) !== u))
          return;
      } finally {
        if (o) throw n;
      }
    }
    return a;
  }
}

function _checkIfArray(r) {
  if (Array.isArray(r)) return r;
}

(function ($) {
  var modalTemplate = document.getElementById("tmpl-modal-template-condition");
  var conditionTemplate = document.getElementById(
    "tmpl-elementor-new-template",
  );

  var templateType = "";
  var postId = 0;
  var newConditions = [];
  var oldConditionCache = "";
  // Later templates of a type stay empty. wp_localize_script casts false to "".
  var skipDefaultPrefill = false;
  if (
    typeof zyreTemplateInfo !== "undefined" &&
    Object.prototype.hasOwnProperty.call(
      zyreTemplateInfo,
      "applyDefaultCondition",
    ) &&
    !zyreTemplateInfo.hasDisplayConditions &&
    !zyreTemplateInfo.applyDefaultCondition
  ) {
    skipDefaultPrefill = true;
  }
  if (typeof elementor !== "undefined") {
    elementor.on("panel:init", function ($e) {
      postId = elementor.config.document.id;
      fetchTemplateType(postId);
      fetchTemplateConditions(postId);
      if ("loop-template" != zyreTemplateInfo.templateType) {
        elementor
          .getPanelView()
          .footer.currentView.addSubMenuItem("saver-options", {
            before: "save-draft",
            name: "zyreconditions",
            icon: "zyre-template-elements",
            title: window.wp
              ? window.wp.i18n.__(
                  "Template Conditions",
                  "zyre-elementor-addons",
                )
              : "Template Conditions",
            callback: function callback() {
              return elementor.trigger("zyre:templateCondition");
            },
          });
      }
    });

    elementor.channels.editor.on(
      "elementorThemeBuilder:ApplyPreview",
      function ($e) {
        fetchTemplateType(postId);
      },
    );

    elementor.on("set:page", function ($e) {});
  }

  //Elementor V2 App Bar
  if (typeof elementor !== "undefined") {
    if (
      window.elementorV2 &&
      window.elementorV2.editorAppBar &&
      window.elementorV2.editorAppBar.documentOptionsMenu &&
      "loop-template" != zyreTemplateInfo.templateType
    ) {
      var documentOptionsMenu =
        window.elementorV2.editorAppBar.documentOptionsMenu;
      documentOptionsMenu.registerAction({
        id: "zyre-template-condition",
        group: ["save"],
        priority: 10,
        props: {
          icon: function icon() {
            return React
              ? React.createElement("i", {
                  className: "zy-fonticon zy-Zyre-addons",
                })
              : null;
          },
          title: window.wp
            ? window.wp.i18n.__("Template Conditions", "zyre-elementor-addons")
            : "Template Conditions",
          visible: true,
          onClick: function onClick(e) {
            e.preventDefault();
            return elementor.trigger("zyre:templateCondition");
          },
        },
      });
    }
  }

  $("body").append(modalTemplate.innerHTML);
  if (typeof elementor !== "undefined") {
    elementor.on("zyre:templateCondition", function ($e) {
      //oldConditionCache
      var conditionContainer = $(".zyre-template-condition-wrap");
      if (conditionContainer.html() == "") {
        if (oldConditionCache) {
          conditionContainer.append(oldConditionCache);
        } else if (!skipDefaultPrefill) {
          // First template of this type. Later templates stay empty.
          prefillDefaultConditionRow(conditionContainer);
        }
        conditionContainer.find("select").trigger("change");
        // elementor.trigger("zyre:templateConditionChange");
      }

      // notice remove
      $(".zyre-template-notice").removeClass("error").text("");
      MicroModal.show("modal-new-template-condition");
    });
    elementor.on("zyre:templateConditionChange", function ($e) {
      updateTemplateConditions();
    });
  }

  $(document).on("click", ".zyre-cond-repeater-add", function () {
    var conditionContainer = $(".zyre-template-condition-wrap");
    var uniqify = generateUniqeDom(conditionTemplate.innerHTML);
    conditionContainer.append(uniqify);
    elementor.trigger("zyre:templateConditionChange");
    // zyreladdons_check_contradictory_condition();
  });

  $(document).on("click", ".zyre-template-condition-remove", function () {
    $(this).closest('.zyre-template-condition-item').remove();
    elementor.trigger("zyre:templateConditionChange");
  });

  $(document).on("click", "#zyre-template-save-data", function () {
    saveConditions();
  });

  $(document).on(
    "change",
    ".zyre-template-condition-wrap select",
    function (event) {
      handleSelectChange(event);
      elementor.trigger("zyre:templateConditionChange");
    },
  );

  function generateUniqeDom(dom) {
    var randomid = Math.random().toString(36).replace("0.", "");
    dom = dom.replace(/{{([^{}]+)}}/g, randomid);
    return dom;
  }

  /**
   * Default condition strings — must match Conditions_Manager::get_default_condition().
   * Used only for the first template of a type. Later templates stay empty.
   */
  function getDefaultConditionName() {
    var type =
      templateType ||
      (typeof zyreTemplateInfo !== "undefined"
        ? zyreTemplateInfo.templateType
        : "");
    if ("archive" === type) {
      return "archive";
    }
    if ("single" === type) {
      return "singular";
    }
    // header / footer → Entire Site
    return "general";
  }

  function prefillDefaultConditionRow(conditionContainer) {
    var uniqify = generateUniqeDom(conditionTemplate.innerHTML);
    conditionContainer.append(uniqify);
    var nameSelect = conditionContainer
      .find(".zyre-template-condition-item")
      .last()
      .find(".zyre-tce-name select");
    nameSelect.val(getDefaultConditionName());
  }

  function handleSelectChange(event) {
    if (event.target.localName == "select") {
      var parentID = event.target.dataset.parent;
      var selectedType = event.target.dataset.setting;
      var selected = event.target.value;
      var type = $("[data-id='type-" + parentID + "']");
      var name = $("[data-id='name-" + parentID + "']");
      var sub_name = $("[data-id='sub_name-" + parentID + "']");
      var sub_id = $("[data-id='sub_id-" + parentID + "']");
      if (selectedType == "type") {
        //ToDo: Add prefix icon later on
      }
      if (selectedType == "name") {
        if (selected == "general") {
          sub_name.val("").trigger("change");
          sub_id.val("").trigger("change");
          sub_name.parent().hide();
          sub_id.parent().hide();
        } else {
          sub_name.parent().show();
          var selectedVal = sub_name.data("selected")
            ? sub_name.data("selected")
            : "";
          add_sub_name(sub_name, name.val(), selectedVal);
        }
      }
      if (selectedType == "sub_name") {
        var dataPair =
          typeof ZyreTemplate !== "undefined" && ZyreTemplate.conditionsSubNames
            ? ZyreTemplate.conditionsSubNames
            : {};
        if (dataPair.hasOwnProperty(selected)) {
          // Toggle Visibility
          sub_id.parent().show();

          var dataType = dataPair[selected];
          var prevVal = $(event.target).data("selected") || "";
          var dataVal = selected;

          // Only run if value actually changed
          if (prevVal !== dataVal) {
            sub_id.val("").trigger("change");
          }

          if (["post", "page"].includes(dataType)) {
            dataVal = dataType;
            dataType = "post";
          }
          if (["post_types"].includes(dataType)) {
            dataType = "post";
          }
          if (["category", "post_tag"].includes(dataType)) {
            dataVal = dataType;
            dataType = "tax";
          }
          sub_id.select2({
            ajax: {
              url: ajaxurl,
              dataType: "json",
              delay: 250,
              data: function (params) {
                var query = {
                  nonce: ZyreAddonsEditor.editor_nonce,
                  action: "zyreladdons_condition_autocomplete",
                  q: params.term,
                  object_type: dataType,
                  object_term: dataVal,
                };
                return query;
              },
              processResults: function (response) {
                if (!response.success || response.data.length === 0) {
                  return {
                    results: [
                      {
                        id: -1,
                        text: "No results found",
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
            },
            minimumInputLength: 2,
            cache: true,
            placeholder: "All／None",
            allowClear: true,
            dropdownCssClass: "zyre-template-condition-dropdown",
          });
        } else {
          // clear value
          sub_id.val("").trigger("change");

          sub_id.parent().hide();
        }
      }
      if (selectedType == "sub_id") {
      }
    }
  }

  function updateTemplateConditions() {
    var conditions = [];
    var conditionItems = $(".zyre-template-condition-wrap").find(
      ".zyre-template-condition-item",
    );

    conditionItems.each(function () {
      var type = $(this).find(".zyre-tce-type select").val() || "";
      var name = $(this).find(".zyre-tce-name select").val() || "";
      var sub_name = $(this).find(".zyre-tce-sub_name select").val() || "";
      var sub_id = $(this).find(".zyre-tce-sub_id select").val() || "";

      if (!type || !name) {
        return;
      }

      var localCond = type + "/" + name;

      if (sub_name) {
        localCond += "/" + sub_name;
      }

      if (typeof sub_id === "string" && sub_id.trim()) {
        localCond += "/" + sub_id.trim();
      }

      conditions.push(localCond);
    });

    newConditions = conditions;
  }

  function fetchTemplateType(id) {
    jQuery.ajax({
      url: ajaxurl,
      type: "get",
      dataType: "json",
      data: {
        nonce: ZyreAddonsEditor.editor_nonce,
        action: "zyreladdons_condition_template_type", // AJAX action for admin-ajax.php
        post_id: id,
      },
      success: function (response) {
        if (response && response.data) {
          templateType = response.data;
        }
      },
    });
  }

  function fetchTemplateConditions(id) {
    jQuery.ajax({
      url: ajaxurl,
      type: "get",
      dataType: "json",
      data: {
        nonce: ZyreAddonsEditor.editor_nonce,
        action: "zyreladdons_condition_current",
        // AJAX action for admin-ajax.php
        template_id: id,
      },
      success: function success(response) {
        if (
          response &&
          response.success &&
          response.data &&
          typeof response.data === "object" &&
          response.data.empty
        ) {
          oldConditionCache = "";
          skipDefaultPrefill = true;
          return;
        }
        if (response && response.success && response.data) {
          oldConditionCache = response.data;
          skipDefaultPrefill = false;
        }
      },
    });
  }

  function add_sub_name(target, dataType, selectedVal) {
    jQuery.ajax({
      url: ajaxurl,
      type: "get",
      dataType: "json",
      data: {
        nonce: ZyreAddonsEditor.editor_nonce,
        action: "zyreladdons_condition_autocomplete",
        // AJAX action for admin-ajax.php
        object_type: dataType,
      },
      success: function success(data) {
        if (data) {
          if (data.data) {
            var optionHTML = populateOption(data.data, selectedVal);
            target.html(optionHTML);
            target.trigger("change");
          }
        }
      },
    });
  }

  function populateOption(optionData, selectedVal) {
    var optionHTML = "";
    for (
      var _i = 0, _Object$entries = Object.entries(optionData);
      _i < _Object$entries.length;
      _i++
    ) {
      var _Object$entries$_i = _sliceIterable(_Object$entries[_i], 2),
        key = _Object$entries$_i[0],
        option = _Object$entries$_i[1];
      if (option.hasOwnProperty("type")) {
        optionHTML += "<optgroup label='" + option.title + "'>";
        for (
          var _i2 = 0, _Object$entries2 = Object.entries(option.conditions);
          _i2 < _Object$entries2.length;
          _i2++
        ) {
          var _Object$entries2$_i = _sliceIterable(_Object$entries2[_i2], 2),
            subkey = _Object$entries2$_i[0],
            suboption = _Object$entries2$_i[1];
          var optionTitle = suboption.title;
          var optionKey = subkey;
          var isDisabled = "";
          var isSelected = selectedVal == optionKey ? " selected" : "";
          optionHTML +=
            "<option value='" +
            optionKey +
            "' " +
            isDisabled +
            isSelected +
            ">" +
            optionTitle +
            "</option>";
        }
        optionHTML += "</optgroup>";
      } else {
        var optionTitle = option.title;
        var optionKey = key;
        var isDisabled = "";
        var isSelected = selectedVal == optionKey ? " selected" : "";
        optionHTML +=
          "<option value='" +
          optionKey +
          "' " +
          isDisabled +
          isSelected +
          ">" +
          optionTitle +
          "</option>";
      }
    }
    return optionHTML;
  }

  function saveConditions() {
    // Legacy Elementor publish button (removed in newer top-bar UI). Optional only.
    var $elBtn = document.getElementById(
      "elementor-panel-saver-button-publish",
    );
    var $saveBtn = document.getElementById("zyre-template-save-data");
    if ($elBtn) {
      $elBtn.classList.add("elementor-button-state");
    }
    if ($saveBtn) {
      $saveBtn.classList.add("elementor-button-state");
      $saveBtn.disabled = true;
    }
    postId = elementor.config.document.id;
    jQuery.ajax({
      url: ajaxurl,
      type: "post",
      dataType: "json",
      data: {
        nonce: ZyreAddonsEditor.editor_nonce,
        action: "zyreladdons_condition_update",
        // AJAX action for admin-ajax.php
        conds: newConditions,
        template_id: postId,
      },
      success: function success(response) {
        if (response) {
          if (response.success) {
            MicroModal.close("modal-new-template-condition");
            $(".zyre-template-notice").removeClass("error").text("");
            // Keep modal cache in sync (e.g. empty save re-applied defaults server-side).
            fetchTemplateConditions(postId);
            $(".zyre-template-condition-wrap").empty();
          } else {
            // show notice
            if (
              response.hasOwnProperty("data") &&
              response.data.hasOwnProperty("msg")
            ) {
              $(".zyre-template-notice")
                .addClass("error")
                .text(response.data.msg);
            } else {
              MicroModal.close("modal-new-template-condition");
              $(".zyre-template-notice").removeClass("error").text("");
            }
          }
        }
      },
      complete: function complete() {
        if ($elBtn) {
          $elBtn.classList.remove("elementor-button-state");
        }
        if ($saveBtn) {
          $saveBtn.classList.remove("elementor-button-state");
          $saveBtn.disabled = false;
        }
      },
    });
  }

  // Do not auto-open the conditions modal on save/publish.
  // PHP applies type defaults silently via elementor/document/after_save when meta is empty.
  elementor.saver.on("after:save", function (data) {
    if (
      data.status != "inherit" &&
      "loop-template" != zyreTemplateInfo.templateType
    ) {
      postId = elementor.config.document.id;
      // Refresh modal row cache so Template Conditions reflects defaults without opening.
      fetchTemplateConditions(postId);
      $(".zyre-template-condition-wrap").empty();
    }
  });
})(jQuery);
