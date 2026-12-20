/**
 * Elementor editor request guard (editor only).
 *
 * 1. Batches and caches `wp.media` attachment reads. Each rendered media control calls
 *    `wp.media.attachment( id ).fetch()`, so opening a repeater with many images fires one
 *    `get-attachment` request per image. Reads queued within a short window go out as one
 *    `query-attachments` request; IDs already fetched in this session are served from the model.
 * 2. Retries a `render_widget` request once when the response is not valid JSON or a 5xx,
 *    otherwise Elementor leaves `elementor-loading` on the widget forever.
 *
 * @package ZyreAddons
 */
(function ($, _, wp, elementor) {
	'use strict';

	var BATCH_DELAY = 40;
	var BATCH_SIZE = 100;
	var RENDER_RETRY_DELAY = 1000;

	function initAttachmentBatching() {
		if (!wp || !wp.media || !wp.media.model || !wp.media.model.Attachment || !wp.media.ajax) {
			return;
		}

		var proto = wp.media.model.Attachment.prototype;

		if (proto.zyreladdonsBatched) {
			return;
		}

		var originalSync = proto.sync;
		var fetched = {};
		var pending = {};
		var queue = [];
		var timer = null;

		function toId(id) {
			id = parseInt(id, 10);
			return id > 0 ? id : 0;
		}

		function invalidate(id) {
			id = toId(id);
			if (id) {
				delete fetched[id];
			}
		}

		function settle(id, resp) {
			var entry = pending[id];
			if (!entry) {
				return;
			}
			delete pending[id];
			entry.deferred.resolve(resp);
			// Marked after resolving so the `change` fired by the callers' model.set() does not invalidate it.
			fetched[id] = true;
		}

		function reject(id, args) {
			var entry = pending[id];
			if (!entry) {
				return;
			}
			delete pending[id];
			entry.deferred.rejectWith(entry.model, args);
		}

		function fallback(ids) {
			_.each(ids, function (id) {
				var entry = pending[id];
				if (!entry) {
					return;
				}
				originalSync.call(entry.model, 'read', entry.model, {})
					.done(function (resp) {
						settle(id, resp);
					})
					.fail(function () {
						reject(id, arguments);
					});
			});
		}

		function requestBatch(ids) {
			if (ids.length < 2) {
				fallback(ids);
				return;
			}

			wp.media.ajax('query-attachments', {
				data: {
					query: {
						post__in: ids,
						posts_per_page: ids.length,
						orderby: 'post__in'
					}
				}
			}).done(function (items) {
				var found = {};
				var missing = [];

				_.each(items, function (item) {
					if (item && toId(item.id)) {
						found[toId(item.id)] = item;
					}
				});

				_.each(ids, function (id) {
					if (found[id]) {
						settle(id, found[id]);
					} else {
						missing.push(id);
					}
				});

				fallback(missing);
			}).fail(function () {
				fallback(ids);
			});
		}

		function flush() {
			var ids = queue.splice(0, queue.length);
			timer = null;

			while (ids.length) {
				requestBatch(ids.splice(0, BATCH_SIZE));
			}
		}

		function read(model, id, options) {
			var deferred = $.Deferred();
			var promise;
			var entry;

			if (options.success) {
				deferred.done(options.success);
			}
			if (options.error) {
				deferred.fail(options.error);
			}

			promise = deferred.promise();
			promise.abort = function () {
				return promise;
			};

			if (fetched[id] && model.get('url') && model.get('date')) {
				// Served from the model so later local edits (alt text, title) are never overwritten.
				deferred.resolveWith(model, [_.clone(model.attributes)]);
				return promise;
			}

			entry = pending[id];
			if (!entry) {
				entry = pending[id] = { deferred: $.Deferred(), model: model };
				queue.push(id);
				if (!timer) {
					timer = setTimeout(flush, BATCH_DELAY);
				}
			}

			entry.deferred
				.done(function (resp) {
					deferred.resolveWith(model, [_.clone(resp)]);
				})
				.fail(function () {
					deferred.rejectWith(model, arguments);
				});

			return promise;
		}

		proto.sync = function (method, model, options) {
			var id = toId(this.id);

			if ('read' !== method || !id || (options && options.data)) {
				if (id && 'read' !== method) {
					invalidate(id);
				}
				return originalSync.apply(this, arguments);
			}

			return read(this, id, options || {});
		};
		proto.zyreladdonsBatched = true;

		// Any change to a model (media modal edit, upload, library refresh) drops it from the cache.
		if (wp.media.model.Attachments && wp.media.model.Attachments.all) {
			wp.media.model.Attachments.all.on('change', function (model) {
				invalidate(model.id);
			});
		}

		// Attachments put into a media frame selection are re-read on the next fetch.
		if (wp.media.model.Selection) {
			var originalAdd = wp.media.model.Selection.prototype.add;

			wp.media.model.Selection.prototype.add = function (models) {
				_.each(_.isArray(models) ? models : [models], function (model) {
					if (model) {
						invalidate(model.id);
					}
				});
				return originalAdd.apply(this, arguments);
			};
		}
	}

	function initRenderGuard() {
		var retried = {};

		function getRenderIds(settings) {
			var data = settings && settings.data;
			var params;
			var actions;

			if ('string' !== typeof data || -1 === data.indexOf('render_widget')) {
				return [];
			}

			try {
				params = new URLSearchParams(data);
				if ('elementor_ajax' !== params.get('action')) {
					return [];
				}
				actions = JSON.parse(params.get('actions') || '{}');
			} catch (e) {
				return [];
			}

			return _.filter(_.keys(actions), function (key) {
				return actions[key] && 'render_widget' === actions[key].action;
			});
		}

		function findContainer(cid) {
			var documents = elementor.documents && elementor.documents.documents ? _.values(elementor.documents.documents) : [];
			var found = null;

			function walk(container) {
				if (found || !container) {
					return;
				}
				if (container.model && container.model.cid === cid) {
					found = container;
					return;
				}
				_.each(container.children || [], walk);
			}

			_.each(documents, function (document) {
				walk(document.container);
			});

			return found;
		}

		$(document).on('ajaxSuccess', function (event, xhr, settings) {
			_.each(getRenderIds(settings), function (cid) {
				delete retried[cid];
			});
		});

		$(document).on('ajaxError', function (event, xhr, settings) {
			var status = xhr ? xhr.status : 0;

			// Aborted / offline requests (status 0) are Elementor's own cancellations.
			if (!(status >= 500 || (status >= 200 && status < 300))) {
				return;
			}

			_.each(getRenderIds(settings), function (cid) {
				var container = findContainer(cid);

				if (!container) {
					return;
				}

				if (!retried[cid]) {
					retried[cid] = true;
					setTimeout(function () {
						var current = findContainer(cid);
						if (current && current.model && 'function' === typeof current.model.renderRemoteServer) {
							current.model.renderRemoteServer();
						}
					}, RENDER_RETRY_DELAY);
					return;
				}

				delete retried[cid];
				if (container.view && container.view.$el) {
					container.view.$el.removeClass('elementor-loading');
				}
				window.console.warn('Zyre Addons: widget render failed twice (invalid server response), element ' + (container.id || cid) + '.');
			});
		});
	}

	initAttachmentBatching();

	if (elementor) {
		initRenderGuard();
	}
})(jQuery, window._, window.wp, window.elementor);
