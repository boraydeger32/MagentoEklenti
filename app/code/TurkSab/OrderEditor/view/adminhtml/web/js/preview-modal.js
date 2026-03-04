/**
 * TurkSab OrderEditor - Preview Modal
 *
 * Displays a modal with a preview of order changes before saving,
 * including a diff view of modified fields and totals comparison.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Ui/js/modal/modal',
    'jquery/ui'
], function ($, $t, modal) {
    'use strict';

    $.widget('turksab.previewModal', {
        options: {
            modalTitle: '',
            modalClass: 'turksab-ordereditor-preview-modal',
            confirmButtonLabel: '',
            cancelButtonLabel: '',
            onConfirm: null
        },

        /**
         * @type {jQuery|null}
         * @private
         */
        _modalElement: null,

        /** @private */
        _create: function () {
            this.options.modalTitle = this.options.modalTitle || $t('Preview Changes');
            this.options.confirmButtonLabel = this.options.confirmButtonLabel || $t('Save Changes');
            this.options.cancelButtonLabel = this.options.cancelButtonLabel || $t('Cancel');
        },

        /**
         * Open the preview modal with the given content
         * @param {string} html - HTML content to display
         * @param {Object} [options] - Additional options
         */
        open: function (html, options) {
            var self = this,
                settings = $.extend({}, this.options, options || {});

            this._destroyExisting();

            this._modalElement = $('<div/>').html(html);

            modal({
                title: settings.modalTitle,
                type: 'slide',
                innerScroll: true,
                modalClass: settings.modalClass,
                buttons: [
                    {
                        text: settings.cancelButtonLabel,
                        class: 'action-secondary',

                        /** Close modal */
                        click: function () {
                            this.closeModal();
                        }
                    },
                    {
                        text: settings.confirmButtonLabel,
                        class: 'action-primary',

                        /** Confirm and save */
                        click: function () {
                            this.closeModal();

                            if (typeof settings.onConfirm === 'function') {
                                settings.onConfirm();
                            }
                        }
                    }
                ],
                closed: function () {
                    self._modalElement.remove();
                    self._modalElement = null;
                }
            }, this._modalElement);

            this._modalElement.modal('openModal');
        },

        /**
         * Close the currently open modal
         */
        close: function () {
            if (this._modalElement) {
                this._modalElement.modal('closeModal');
            }
        },

        /**
         * Destroy existing modal if open
         * @private
         */
        _destroyExisting: function () {
            if (this._modalElement) {
                try {
                    this._modalElement.modal('closeModal');
                } catch (e) {
                    // Modal may already be destroyed
                }

                this._modalElement.remove();
                this._modalElement = null;
            }
        },

        /**
         * Build preview HTML from a diff data object
         * @param {Object} diffData - Object containing before/after values
         * @returns {string}
         */
        buildPreviewHtml: function (diffData) {
            var html = '<div class="turksab-ordereditor-preview-content">',
                sections = diffData.sections || [];

            if (!sections.length) {
                html += '<p class="turksab-ordereditor-no-changes">' + $t('No changes detected.') + '</p>';
                html += '</div>';

                return html;
            }

            $.each(sections, function (index, section) {
                html += '<div class="turksab-ordereditor-preview-section">';
                html += '<h3>' + $t(section.label) + '</h3>';
                html += '<table class="turksab-ordereditor-preview-table">';
                html += '<thead><tr>';
                html += '<th>' + $t('Field') + '</th>';
                html += '<th>' + $t('Before') + '</th>';
                html += '<th>' + $t('After') + '</th>';
                html += '</tr></thead><tbody>';

                $.each(section.changes || [], function (i, change) {
                    var rowClass = change.type === 'added' ? 'turksab-diff-added' :
                        change.type === 'removed' ? 'turksab-diff-removed' : 'turksab-diff-modified';

                    html += '<tr class="' + rowClass + '">';
                    html += '<td>' + $t(change.field) + '</td>';
                    html += '<td>' + (change.before || '-') + '</td>';
                    html += '<td>' + (change.after || '-') + '</td>';
                    html += '</tr>';
                });

                html += '</tbody></table></div>';
            });

            if (diffData.totals) {
                html += '<div class="turksab-ordereditor-preview-totals">';
                html += '<h3>' + $t('Order Totals') + '</h3>';
                html += '<table class="turksab-ordereditor-preview-table">';
                html += '<thead><tr>';
                html += '<th>' + $t('Total') + '</th>';
                html += '<th>' + $t('Before') + '</th>';
                html += '<th>' + $t('After') + '</th>';
                html += '</tr></thead><tbody>';

                $.each(diffData.totals, function (i, total) {
                    html += '<tr>';
                    html += '<td>' + $t(total.label) + '</td>';
                    html += '<td>' + total.before + '</td>';
                    html += '<td>' + total.after + '</td>';
                    html += '</tr>';
                });

                html += '</tbody></table></div>';
            }

            html += '</div>';

            return html;
        },

        /** @private */
        _destroy: function () {
            this._destroyExisting();
            this._super();
        }
    });

    return $.turksab.previewModal;
});
