/**
 * TurkSab OrderEditor - Diff Viewer
 *
 * Renders a visual diff comparison between original and modified order data,
 * highlighting added, removed, and changed fields.
 */
define([
    'jquery',
    'mage/translate',
    'jquery/ui'
], function ($, $t) {
    'use strict';

    $.widget('turksab.diffViewer', {
        options: {
            containerSelector: '.turksab-ordereditor-diff-container',
            addedClass: 'turksab-diff-added',
            removedClass: 'turksab-diff-removed',
            modifiedClass: 'turksab-diff-modified',
            unchangedClass: 'turksab-diff-unchanged',
            showUnchanged: false
        },

        /** @private */
        _create: function () {
            this._initContainer();
        },

        /**
         * Initialize the diff container
         * @private
         */
        _initContainer: function () {
            if (!this.element.find(this.options.containerSelector).length) {
                this.element.append(
                    '<div class="' + this.options.containerSelector.replace('.', '') + '"></div>'
                );
            }
        },

        /**
         * Render a diff from two data objects
         * @param {Object} original - Original order data
         * @param {Object} modified - Modified order data
         * @returns {jQuery} The diff container element
         */
        render: function (original, modified) {
            var container = this.element.find(this.options.containerSelector),
                changes = this._computeChanges(original, modified);

            container.empty();

            if (!changes.length) {
                container.html(
                    '<p class="turksab-ordereditor-no-changes">' +
                    $t('No changes detected.') +
                    '</p>'
                );

                return container;
            }

            container.append(this._buildDiffTable(changes));

            return container;
        },

        /**
         * Render diff from pre-computed change list
         * @param {Array} changes - Array of change objects
         * @returns {jQuery} The diff container element
         */
        renderChanges: function (changes) {
            var container = this.element.find(this.options.containerSelector);

            container.empty();

            if (!changes.length) {
                container.html(
                    '<p class="turksab-ordereditor-no-changes">' +
                    $t('No changes detected.') +
                    '</p>'
                );

                return container;
            }

            container.append(this._buildDiffTable(changes));

            return container;
        },

        /**
         * Compute changes between two objects
         * @param {Object} original
         * @param {Object} modified
         * @returns {Array}
         * @private
         */
        _computeChanges: function (original, modified) {
            var changes = [],
                self = this,
                allKeys = {};

            $.each(original, function (key) {
                allKeys[key] = true;
            });

            $.each(modified, function (key) {
                allKeys[key] = true;
            });

            $.each(allKeys, function (key) {
                var origVal = original.hasOwnProperty(key) ? original[key] : undefined,
                    modVal = modified.hasOwnProperty(key) ? modified[key] : undefined,
                    change;

                if (origVal === undefined) {
                    changes.push({
                        field: key,
                        type: 'added',
                        before: '',
                        after: self._formatValue(modVal)
                    });
                } else if (modVal === undefined) {
                    changes.push({
                        field: key,
                        type: 'removed',
                        before: self._formatValue(origVal),
                        after: ''
                    });
                } else if (String(origVal) !== String(modVal)) {
                    changes.push({
                        field: key,
                        type: 'modified',
                        before: self._formatValue(origVal),
                        after: self._formatValue(modVal)
                    });
                } else if (self.options.showUnchanged) {
                    changes.push({
                        field: key,
                        type: 'unchanged',
                        before: self._formatValue(origVal),
                        after: self._formatValue(modVal)
                    });
                }
            });

            return changes;
        },

        /**
         * Build an HTML table from a list of changes
         * @param {Array} changes
         * @returns {string}
         * @private
         */
        _buildDiffTable: function (changes) {
            var self = this,
                html = '<table class="turksab-ordereditor-diff-table">';

            html += '<thead><tr>';
            html += '<th>' + $t('Field') + '</th>';
            html += '<th>' + $t('Original Value') + '</th>';
            html += '<th>' + $t('New Value') + '</th>';
            html += '<th>' + $t('Status') + '</th>';
            html += '</tr></thead><tbody>';

            $.each(changes, function (index, change) {
                var cssClass = self._getChangeClass(change.type),
                    statusLabel = self._getStatusLabel(change.type);

                html += '<tr class="' + cssClass + '">';
                html += '<td>' + self._escapeHtml(change.field) + '</td>';
                html += '<td>' + self._escapeHtml(change.before) + '</td>';
                html += '<td>' + self._escapeHtml(change.after) + '</td>';
                html += '<td><span class="turksab-diff-status turksab-diff-status-' + change.type + '">' +
                    statusLabel + '</span></td>';
                html += '</tr>';
            });

            html += '</tbody></table>';

            return html;
        },

        /**
         * Get CSS class for a change type
         * @param {string} type
         * @returns {string}
         * @private
         */
        _getChangeClass: function (type) {
            switch (type) {
                case 'added':
                    return this.options.addedClass;
                case 'removed':
                    return this.options.removedClass;
                case 'modified':
                    return this.options.modifiedClass;
                default:
                    return this.options.unchangedClass;
            }
        },

        /**
         * Get human-readable status label
         * @param {string} type
         * @returns {string}
         * @private
         */
        _getStatusLabel: function (type) {
            switch (type) {
                case 'added':
                    return $t('Added');
                case 'removed':
                    return $t('Removed');
                case 'modified':
                    return $t('Modified');
                default:
                    return $t('Unchanged');
            }
        },

        /**
         * Format a value for display
         * @param {*} value
         * @returns {string}
         * @private
         */
        _formatValue: function (value) {
            if (value === null || value === undefined) {
                return '';
            }

            if (typeof value === 'object') {
                return JSON.stringify(value);
            }

            return String(value);
        },

        /**
         * Escape HTML entities
         * @param {string} str
         * @returns {string}
         * @private
         */
        _escapeHtml: function (str) {
            if (!str) {
                return '';
            }

            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
    });

    return $.turksab.diffViewer;
});
