/**
 * TurkSab OrderEditor - Main Controller
 *
 * Orchestrates the order editing workflow including tab navigation,
 * form submission, preview, and rollback actions.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Ui/js/modal/modal',
    'Magento_Ui/js/modal/confirm',
    'mage/url',
    'jquery/ui'
], function ($, $t, modal, confirm, urlBuilder) {
    'use strict';

    $.widget('turksab.orderEditor', {
        options: {
            orderId: null,
            formSelector: '#edit_form',
            tabsSelector: '.turksab-ordereditor-tabs-container',
            saveUrl: '',
            validateUrl: '',
            previewUrl: '',
            rollbackUrl: '',
            formKey: ''
        },

        /** @private */
        _create: function () {
            this._initTabs();
            this._bindEvents();
        },

        /**
         * Initialize tab navigation
         * @private
         */
        _initTabs: function () {
            var self = this;

            this.element.on('click', '.turksab-ordereditor-tab-link', function (e) {
                e.preventDefault();
                var tabId = $(this).data('tab');

                self._activateTab(tabId);
            });
        },

        /**
         * Activate a specific tab
         * @param {string} tabId
         * @private
         */
        _activateTab: function (tabId) {
            this.element.find('.turksab-ordereditor-tab-link').removeClass('active');
            this.element.find('.turksab-ordereditor-tab-link[data-tab="' + tabId + '"]').addClass('active');
            this.element.find('.turksab-ordereditor-tab-content').hide();
            this.element.find('#turksab_ordereditor_' + tabId).show();
        },

        /**
         * Bind UI events
         * @private
         */
        _bindEvents: function () {
            var self = this;

            this.element.on('click', '.turksab-ordereditor-save-btn', function (e) {
                e.preventDefault();
                self.save();
            });

            this.element.on('click', '.turksab-ordereditor-preview-btn', function (e) {
                e.preventDefault();
                self.preview();
            });

            this.element.on('click', '.turksab-ordereditor-rollback-btn', function (e) {
                e.preventDefault();
                self.rollback();
            });
        },

        /**
         * Collect form data from all tabs
         * @returns {Object}
         */
        getFormData: function () {
            var form = this.element.find(this.options.formSelector),
                data = {};

            form.find('input, select, textarea').each(function () {
                var name = $(this).attr('name'),
                    value = $(this).val();

                if (name) {
                    data[name] = value;
                }
            });

            data.order_id = this.options.orderId;
            data.form_key = this.options.formKey;

            return data;
        },

        /**
         * Validate form data via AJAX
         * @param {Function} callback
         */
        validate: function (callback) {
            var self = this;

            if (!this.options.validateUrl) {
                if (typeof callback === 'function') {
                    callback(true);
                }
                return;
            }

            $.ajax({
                url: this.options.validateUrl,
                type: 'POST',
                dataType: 'json',
                data: this.getFormData(),
                showLoader: true,

                /** @param {Object} response */
                success: function (response) {
                    if (response.error) {
                        self._showErrors(response.messages || [$t('Validation failed.')]);

                        if (typeof callback === 'function') {
                            callback(false);
                        }
                    } else if (typeof callback === 'function') {
                        callback(true);
                    }
                },

                /** @param {Object} jqXHR */
                error: function (jqXHR) {
                    self._showErrors([$t('An error occurred during validation. Please try again.')]);

                    if (typeof callback === 'function') {
                        callback(false);
                    }
                }
            });
        },

        /**
         * Save order changes
         */
        save: function () {
            var self = this;

            this.validate(function (isValid) {
                if (!isValid) {
                    return;
                }

                confirm({
                    title: $t('Save Order Changes'),
                    content: $t('Are you sure you want to save the changes to this order? This action will be recorded in the edit history.'),
                    actions: {
                        /** Confirm callback */
                        confirm: function () {
                            self._submitSave();
                        }
                    }
                });
            });
        },

        /**
         * Submit save request via AJAX
         * @private
         */
        _submitSave: function () {
            var self = this;

            $.ajax({
                url: this.options.saveUrl,
                type: 'POST',
                dataType: 'json',
                data: this.getFormData(),
                showLoader: true,

                /** @param {Object} response */
                success: function (response) {
                    if (response.error) {
                        self._showErrors(response.messages || [$t('Save failed.')]);
                    } else {
                        self._showSuccess(response.message || $t('Order has been updated successfully.'));

                        if (response.redirect) {
                            window.location.href = response.redirect;
                        }
                    }
                },

                /** @param {Object} jqXHR */
                error: function (jqXHR) {
                    self._showErrors([$t('An error occurred while saving. Please try again.')]);
                }
            });
        },

        /**
         * Preview changes before saving
         */
        preview: function () {
            var self = this;

            this.validate(function (isValid) {
                if (!isValid) {
                    return;
                }

                $.ajax({
                    url: self.options.previewUrl,
                    type: 'POST',
                    dataType: 'json',
                    data: self.getFormData(),
                    showLoader: true,

                    /** @param {Object} response */
                    success: function (response) {
                        if (response.error) {
                            self._showErrors(response.messages || [$t('Preview failed.')]);
                        } else {
                            self._showPreviewModal(response.html || response.diff || '');
                        }
                    },

                    /** @param {Object} jqXHR */
                    error: function (jqXHR) {
                        self._showErrors([$t('An error occurred while generating preview.')]);
                    }
                });
            });
        },

        /**
         * Display preview modal with diff content
         * @param {string} html
         * @private
         */
        _showPreviewModal: function (html) {
            var modalElement = $('<div/>').html(html);

            modal({
                title: $t('Preview Changes'),
                type: 'slide',
                innerScroll: true,
                modalClass: 'turksab-ordereditor-preview-modal',
                buttons: [{
                    text: $t('Close'),
                    class: 'action-secondary',

                    /** Close modal */
                    click: function () {
                        this.closeModal();
                    }
                }]
            }, modalElement);

            modalElement.modal('openModal');
        },

        /**
         * Rollback order to a previous state
         */
        rollback: function () {
            var self = this,
                historyId = this.element.find('.turksab-ordereditor-history-select').val();

            if (!historyId) {
                self._showErrors([$t('Please select a history entry to rollback to.')]);
                return;
            }

            confirm({
                title: $t('Rollback Order'),
                content: $t('Are you sure you want to rollback this order to the selected state? This action cannot be undone.'),
                actions: {
                    /** Confirm callback */
                    confirm: function () {
                        $.ajax({
                            url: self.options.rollbackUrl,
                            type: 'POST',
                            dataType: 'json',
                            data: {
                                order_id: self.options.orderId,
                                history_id: historyId,
                                form_key: self.options.formKey
                            },
                            showLoader: true,

                            /** @param {Object} response */
                            success: function (response) {
                                if (response.error) {
                                    self._showErrors(response.messages || [$t('Rollback failed.')]);
                                } else {
                                    self._showSuccess(response.message || $t('Order has been rolled back successfully.'));

                                    if (response.redirect) {
                                        window.location.href = response.redirect;
                                    } else {
                                        window.location.reload();
                                    }
                                }
                            },

                            /** @param {Object} jqXHR */
                            error: function (jqXHR) {
                                self._showErrors([$t('An error occurred during rollback.')]);
                            }
                        });
                    }
                }
            });
        },

        /**
         * Display error messages
         * @param {Array} messages
         * @private
         */
        _showErrors: function (messages) {
            var container = this.element.find('.turksab-ordereditor-messages');

            if (!container.length) {
                container = $('<div class="turksab-ordereditor-messages"/>');
                this.element.prepend(container);
            }

            container.empty();

            $.each(messages, function (index, message) {
                container.append(
                    '<div class="message message-error error">' +
                    '<div data-ui-id="messages-message-error">' + $t(message) + '</div>' +
                    '</div>'
                );
            });

            $('html, body').animate({scrollTop: container.offset().top - 20}, 300);
        },

        /**
         * Display success message
         * @param {string} message
         * @private
         */
        _showSuccess: function (message) {
            var container = this.element.find('.turksab-ordereditor-messages');

            if (!container.length) {
                container = $('<div class="turksab-ordereditor-messages"/>');
                this.element.prepend(container);
            }

            container.html(
                '<div class="message message-success success">' +
                '<div data-ui-id="messages-message-success">' + $t(message) + '</div>' +
                '</div>'
            );

            $('html, body').animate({scrollTop: container.offset().top - 20}, 300);
        }
    });

    return $.turksab.orderEditor;
});
