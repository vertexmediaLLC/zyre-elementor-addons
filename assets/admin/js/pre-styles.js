(function ($, elementor) {
    // Global flag to track whether styles have been fetched
    window.zyrePreStylesInitialized = window.zyrePreStylesInitialized || {};

    var ZyreStyleSelectControl = elementor.modules.controls.Select.extend({
        onReady: function () {

            window.zyrePreStylesStore = window.zyrePreStylesStore || {};
			window.zyrePreStylesCached = window.zyrePreStylesCached || {};
            window.currentSelectedValue = this.ui.select.val();
			
            // Check if styles have already been fetched for this widget
            if (!window.zyrePreStylesInitialized[this.getWidgetID()]) {
				// The initial preset is only applied when the server reports the widget is not saved yet (newly added).
                this.fetchStyles(this.isDuplicated() ? false : 'unsaved');

                // Mark the styles as fetched for this widget
                window.zyrePreStylesInitialized[this.getWidgetID()] = true;
            }
        },

        onRender: function () {
            this.constructor.__super__.onRender.apply(this, arguments);
            this.addSyncButton();
            this.addClearButton();
        },

		onElementChange: function () {
			this.$el.find('.zyre-reset-style').removeAttr('disabled');
		},

		addSyncButton: function () {
            var self = this,
				$preStyleTitle = this.ui.select.closest('.elementor-control-field').find('.elementor-control-title');

            $preStyleTitle.attr('title', zyrePreStyles.syncTitleText).prepend( '<span class="zyre-sync-button">' + '<i class="eicon-sync" aria-hidden="true"></i>' + '</span>' );

            $preStyleTitle.on("click", function () {
                self.onSyncClick();
            });
        },

		onSyncClick: function () {
			var syncConfirmed = window.confirm(zyrePreStyles.syncStyleAlert);
			if (syncConfirmed) {
				// clear cache for current widget
				delete window.zyrePreStylesCached[this.getWidgetID()];

				// applyInitial=true, isReset=true
				this.fetchStyles(true, true);
			}
        },

        addClearButton: function () {
            var self = this;

            this.ui.select.parent().prev().after(
                '<button class="zyre-reset-style" title="Clear the current preset, reload the editor to repeat this action.">' +
                '<i class="eicon-trash-o" aria-hidden="true"></i> Clear' +
                '</button>'
            );

            this.$el.find(".zyre-reset-style").on("click", function () {
                self.onClearClick();
            });
        },

        onClearClick: function () {
			var selectedValue = this.ui.select.val();
			var styles = this.getStylesMerged(true);
			if (styles[selectedValue]) {
				var confirmed = window.confirm(zyrePreStyles.resetStyleAlert);
				if (confirmed) {
					this.clearStyle(styles[selectedValue]);
				}
            }

			// var editedElementView = elementor.getPanelView().getCurrentPageView().getOption("editedElementView");
			// $e.run("document/elements/reset-style", { container: editedElementView.getContainer() });
        },

        getElementSettingsModel: function () {
            return this.container.settings;
        },

		getWidgetAction: function () {
			var history = this.container.document.history.currentItem?.attributes;

			return history?.action !== undefined ? history.action.toLowerCase() : '';
		},

		isDuplicated: function() {
			return this.getWidgetAction() === 'duplicate';
		},

        getWidgetName: function () {
            return this.getElementSettingsModel().get("widgetType");
        },

		getWidgetID: function () {
			return this.container.model.id;
		},

        fetchStyles: function (applyInitial = false, isReset = false) {
            var self = this;

            if (!this.getWidgetName()) {
                return;
            }

			var postId = this.container.document && this.container.document.id ? this.container.document.id : elementor.config.initial_document.id;

			// Prepare the AJAX request data
			var requestData = {
				action: "zyreladdons_widget_set_prestyle",
				widget: this.getWidgetName(),
				widgetID: this.getWidgetID(),
				post_id: postId,
				security: zyrePreStyles.security
			};

			// Add the 'reset' parameter if isReset is true
			if (isReset) {
				requestData.reset = true;
			}

            $.get(zyrePreStyles.ajaxUrl, requestData).done(function (response) {
                if (response.success) {
                    // Parse and set the styles
                    self.setStyles(response.data);

					// Apply initial design if `applyInitial` is true ('unsaved': only for widgets not in saved data)
                    if (applyInitial === true || (applyInitial === 'unsaved' && !response.saved)) {
						var selectedValue = self.ui.select.val() || 'one';
						var styles = self.getStyles();
						
						if (styles[selectedValue]) {
							self.applyStyle(styles[selectedValue]);
						}
					}
                }
            });
        },

        setStyles: function (data) {
            window.zyrePreStylesStore[this.getWidgetName()] = JSON.parse(data);
        },

        getStyles: function () {
            return window.zyrePreStylesStore[this.getWidgetName()] || {};
        },

        onBaseInputChange: function (event) {
            this.constructor.__super__.onBaseInputChange.apply(this, arguments);

            if (!event.currentTarget.value) {
                return;
            }

			var selectedValue = event.currentTarget.value;

			// Cache the current style before switching
			this.cacheCurrentStyle( window.currentSelectedValue );

			// Update the stored value to the newly selected value
			window.currentSelectedValue = selectedValue;

			var styles = this.getStylesMerged();
			if (styles[selectedValue]) {
				this.applyStyle(styles[selectedValue]);
            }
        },

		cacheCurrentStyle: function (selectedValue) {
			var currentSettings = this.getElementSettingsModel().toJSON();

			// Fix pre-selected style option value before switching to another.
			var selectSettingKey = this.ui.select.attr('data-setting') || '';
			if( currentSettings.hasOwnProperty(selectSettingKey) ) {
				currentSettings[selectSettingKey] = selectedValue;
			}

			// Get the Widget's ID and store it.
			var cacheID = this.getWidgetID();
			
			// Ensure the widget-specific cache exists
			if (!window.zyrePreStylesCached[cacheID]) {
				window.zyrePreStylesCached[cacheID] = {};
			}

			// Ensure the selected style cache exists
			if (!window.zyrePreStylesCached[cacheID][selectedValue]) {
				window.zyrePreStylesCached[cacheID][selectedValue] = {};
			}
		
			// Cache the current settings under the selected value
			window.zyrePreStylesCached[cacheID][selectedValue] = currentSettings;
		},

		getStylesCached: function () {
			return window.zyrePreStylesCached || {};
		},

		getStylesMerged: function (isReset = false) {
			var stylesCachedAll = this.getStylesCached();
			var stylesCached = stylesCachedAll[this.getWidgetID()];
			var preStyles = this.getStyles();
			var styles = isReset ? { ...stylesCached, ...preStyles } : { ...preStyles, ...stylesCached };

			return styles;
		},

        applyStyle: function (styleData) {
			
            var controls = this.getElementSettingsModel().controls;
            var updates = {};

            // Prepare the updates object
            _.each(controls, function (control, controlName) {
				if (control.type === "repeater") {
					return; // continue to next iteration
				}
				
                if (styleData.hasOwnProperty(controlName)) {
                    // If the value is empty, clear the field
                    if (styleData[controlName] === "") {
                        updates[controlName] = "";
                    } else {
                        updates[controlName] = styleData[controlName];
                    }
                }
            });

            this.commitUpdates(updates);
        },

		commitUpdates: function (updates) {
			var settings = this.getElementSettingsModel();
			var changed = {};

			_.each(updates, function (value, controlName) {
				if (!_.isEqual(settings.get(controlName), value)) {
					changed[controlName] = value;
				}
			});

			if (_.isEmpty(changed)) {
				return;
			}

			// Update the settings and trigger a preview refresh
			settings.setExternalChange(changed);

			// Manually trigger a re-render of the widget
			this.container.render();
		},

		clearStyle: function (styleData) {

			var styleControl = this.getWidgetName().replace(/^zyre-/, "") + "_style";

			var controls = this.getElementSettingsModel().controls;
			var defaults = this.getElementSettingsModel().defaults;
            var updates = {};

            // Prepare the updates object
            _.each(controls, function (control, controlName) {
				if (control.type === "repeater") {
					return; // continue to next iteration
				}
				
                if (styleData.hasOwnProperty(controlName)) {
					
					if( typeof styleControl !== 'undefined' && styleControl === controlName ) {
						return; // continue to next iteration
					}

                    updates[controlName] = defaults[controlName];
                }
            });

            this.commitUpdates(updates);
        },

		resetStyle: function (styleData) {
			
            var defaults = this.getElementSettingsModel().defaults;
			var controls = this.getElementSettingsModel().controls;
            var updates = {};
			
            // Prepare the updates object
            _.each(controls, function (control, controlName) {
				if (control.type === "repeater") {
					return; // continue to next iteration
				}

                if (styleData.hasOwnProperty(controlName)) {
                    // If the value is empty, clear the field
                    if (styleData[controlName] === "") {
                        updates[controlName] = "";
                    } else {
                        updates[controlName] = styleData[controlName];
                    }
                } else {
					updates[controlName] = defaults[controlName];
				}
            });

            this.commitUpdates(updates);
        }
    });

    elementor.addControlView("zyreladdons_style_select", ZyreStyleSelectControl);
})(jQuery, window.elementor);
