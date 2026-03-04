/**
 * TurkSab OrderEditor - Item Editor
 *
 * Handles item editing logic including quantity changes, price updates,
 * item removal, and real-time subtotal recalculation.
 */
define([
    'jquery',
    'mage/translate',
    'Magento_Ui/js/modal/confirm',
    'jquery/ui'
], function ($, $t, confirm) {
    'use strict';

    $.widget('turksab.itemEditor', {
        options: {
            itemTableSelector: '.turksab-ordereditor-items-table',
            priceInputSelector: '.turksab-ordereditor-price-input',
            qtyInputSelector: '.turksab-ordereditor-qty-input',
            removeButtonSelector: '.turksab-ordereditor-remove-item',
            itemRowSelector: '.turksab-ordereditor-item-row',
            removedItemsInputName: 'removed_items[]'
        },

        /**
         * @type {Array}
         * @private
         */
        _removedItems: [],

        /** @private */
        _create: function () {
            this._bindEvents();
        },

        /**
         * Bind item editing events
         * @private
         */
        _bindEvents: function () {
            var self = this;

            this.element.on('change', this.options.priceInputSelector, function () {
                self._onPriceChange($(this));
            });

            this.element.on('change', this.options.qtyInputSelector, function () {
                self._onQtyChange($(this));
            });

            this.element.on('click', this.options.removeButtonSelector, function (e) {
                e.preventDefault();
                self._onRemoveItem($(this));
            });

            this.element.on('keydown', this.options.priceInputSelector + ', ' + this.options.qtyInputSelector, function (e) {
                if (e.keyCode === 13) {
                    e.preventDefault();
                    $(this).trigger('change');
                }
            });
        },

        /**
         * Handle price input change
         * @param {jQuery} input
         * @private
         */
        _onPriceChange: function (input) {
            var value = parseFloat(input.val());

            if (isNaN(value) || value < 0) {
                input.val(input.data('original-value') || '0.00');
                this._showFieldError(input, $t('Please enter a valid price.'));
                return;
            }

            input.val(value.toFixed(2));
            this._clearFieldError(input);
            this._recalculateRow(input.closest(this.options.itemRowSelector));
        },

        /**
         * Handle quantity input change
         * @param {jQuery} input
         * @private
         */
        _onQtyChange: function (input) {
            var value = parseInt(input.val(), 10);

            if (isNaN(value) || value < 0) {
                input.val(input.data('original-value') || '1');
                this._showFieldError(input, $t('Please enter a valid quantity.'));
                return;
            }

            if (value === 0) {
                this._promptRemoveItem(input.closest(this.options.itemRowSelector));
                return;
            }

            input.val(value);
            this._clearFieldError(input);
            this._recalculateRow(input.closest(this.options.itemRowSelector));
        },

        /**
         * Prompt user to confirm item removal when qty is set to 0
         * @param {jQuery} row
         * @private
         */
        _promptRemoveItem: function (row) {
            var self = this,
                itemId = row.data('item-id'),
                qtyInput = row.find(this.options.qtyInputSelector);

            confirm({
                title: $t('Remove Item'),
                content: $t('Setting quantity to 0 will remove this item. Continue?'),
                actions: {
                    /** Confirm callback */
                    confirm: function () {
                        self._removeItem(row, itemId);
                    },

                    /** Cancel callback */
                    cancel: function () {
                        qtyInput.val(qtyInput.data('original-value') || '1');
                    }
                }
            });
        },

        /**
         * Handle remove button click
         * @param {jQuery} button
         * @private
         */
        _onRemoveItem: function (button) {
            var self = this,
                itemId = button.data('item-id'),
                row = button.closest(this.options.itemRowSelector);

            confirm({
                title: $t('Remove Item'),
                content: $t('Are you sure you want to remove this item from the order?'),
                actions: {
                    /** Confirm callback */
                    confirm: function () {
                        self._removeItem(row, itemId);
                    }
                }
            });
        },

        /**
         * Remove an item row and track it for submission
         * @param {jQuery} row
         * @param {number} itemId
         * @private
         */
        _removeItem: function (row, itemId) {
            this._removedItems.push(itemId);

            row.addClass('turksab-ordereditor-item-removed');
            row.find('input').prop('disabled', true);
            row.find(this.options.removeButtonSelector).hide();

            var undoButton = $(
                '<button type="button" class="action-default scalable turksab-ordereditor-undo-remove" ' +
                'data-item-id="' + itemId + '" title="' + $t('Undo Remove') + '">' +
                '<span>' + $t('Undo') + '</span></button>'
            );

            var self = this;

            undoButton.on('click', function (e) {
                e.preventDefault();
                self._undoRemoveItem(row, itemId);
            });

            row.find('.col-actions').append(undoButton);
            this._addRemovedItemInput(itemId);
            this._updateItemCount();
        },

        /**
         * Undo item removal
         * @param {jQuery} row
         * @param {number} itemId
         * @private
         */
        _undoRemoveItem: function (row, itemId) {
            var index = this._removedItems.indexOf(itemId);

            if (index > -1) {
                this._removedItems.splice(index, 1);
            }

            row.removeClass('turksab-ordereditor-item-removed');
            row.find('input').prop('disabled', false);
            row.find(this.options.removeButtonSelector).show();
            row.find('.turksab-ordereditor-undo-remove').remove();
            this._removeRemovedItemInput(itemId);
            this._updateItemCount();
        },

        /**
         * Add hidden input for removed item tracking
         * @param {number} itemId
         * @private
         */
        _addRemovedItemInput: function (itemId) {
            var input = $('<input/>', {
                type: 'hidden',
                name: this.options.removedItemsInputName,
                value: itemId,
                'data-removed-item-id': itemId
            });

            this.element.closest('form').append(input);
        },

        /**
         * Remove hidden input for undone item removal
         * @param {number} itemId
         * @private
         */
        _removeRemovedItemInput: function (itemId) {
            this.element.closest('form')
                .find('input[data-removed-item-id="' + itemId + '"]')
                .remove();
        },

        /**
         * Recalculate row subtotal based on price and quantity
         * @param {jQuery} row
         * @private
         */
        _recalculateRow: function (row) {
            var price = parseFloat(row.find(this.options.priceInputSelector).val()) || 0,
                qty = parseInt(row.find(this.options.qtyInputSelector).val(), 10) || 0,
                subtotal = price * qty;

            row.find('.col-subtotal span').text(this._formatPrice(subtotal));
            row.addClass('turksab-ordereditor-item-changed');
        },

        /**
         * Format price for display
         * @param {number} amount
         * @returns {string}
         * @private
         */
        _formatPrice: function (amount) {
            return '$' + amount.toFixed(2);
        },

        /**
         * Update visible item count
         * @private
         */
        _updateItemCount: function () {
            var totalRows = this.element.find(this.options.itemRowSelector).length,
                removedRows = this._removedItems.length,
                activeCount = totalRows - removedRows;

            this.element.find('.turksab-ordereditor-item-count').text(activeCount);

            if (activeCount === 0) {
                this._showTableMessage($t('All items have been removed. At least one item is required to save.'));
            } else {
                this._clearTableMessage();
            }
        },

        /**
         * Show field-level validation error
         * @param {jQuery} input
         * @param {string} message
         * @private
         */
        _showFieldError: function (input, message) {
            this._clearFieldError(input);

            var errorEl = $('<label class="admin__field-error turksab-ordereditor-field-error">' + message + '</label>');

            input.addClass('admin__control-text--error').after(errorEl);
        },

        /**
         * Clear field-level validation error
         * @param {jQuery} input
         * @private
         */
        _clearFieldError: function (input) {
            input.removeClass('admin__control-text--error');
            input.siblings('.turksab-ordereditor-field-error').remove();
        },

        /**
         * Show a message in the items table area
         * @param {string} message
         * @private
         */
        _showTableMessage: function (message) {
            var container = this.element.find('.turksab-ordereditor-table-message');

            if (!container.length) {
                container = $('<div class="turksab-ordereditor-table-message message message-warning warning"/>');
                this.element.find(this.options.itemTableSelector).after(container);
            }

            container.text(message).show();
        },

        /**
         * Clear table-level message
         * @private
         */
        _clearTableMessage: function () {
            this.element.find('.turksab-ordereditor-table-message').hide();
        },

        /**
         * Get list of removed item IDs
         * @returns {Array}
         */
        getRemovedItems: function () {
            return this._removedItems;
        }
    });

    return $.turksab.itemEditor;
});
