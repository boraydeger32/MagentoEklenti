/**
 * TurkSab OrderEditor - Total Calculator
 *
 * Performs client-side order total recalculation for real-time feedback
 * when editing items, quantities, prices, or discounts.
 */
define([
    'jquery',
    'mage/translate',
    'jquery/ui'
], function ($, $t) {
    'use strict';

    $.widget('turksab.totalCalculator', {
        options: {
            itemRowSelector: '.turksab-ordereditor-item-row',
            priceInputSelector: '.turksab-ordereditor-price-input',
            qtyInputSelector: '.turksab-ordereditor-qty-input',
            discountInputSelector: '.turksab-ordereditor-discount-input',
            subtotalSelector: '.turksab-ordereditor-subtotal',
            grandTotalSelector: '.turksab-ordereditor-grand-total',
            taxTotalSelector: '.turksab-ordereditor-tax-total',
            shippingTotalSelector: '.turksab-ordereditor-shipping-total',
            discountTotalSelector: '.turksab-ordereditor-discount-total',
            rowSubtotalSelector: '.turksab-ordereditor-row-subtotal',
            currencySymbol: '$',
            taxRate: 0,
            shippingAmount: 0,
            precision: 2
        },

        /** @private */
        _create: function () {
            this._bindEvents();
            this.recalculate();
        },

        /**
         * Bind change events to trigger recalculation
         * @private
         */
        _bindEvents: function () {
            var self = this;

            this.element.on(
                'change keyup',
                this.options.priceInputSelector + ', ' +
                this.options.qtyInputSelector + ', ' +
                this.options.discountInputSelector,
                function () {
                    self.recalculate();
                }
            );
        },

        /**
         * Recalculate all order totals
         * @returns {Object} Calculated totals
         */
        recalculate: function () {
            var self = this,
                totals = {
                    subtotal: 0,
                    discount: 0,
                    tax: 0,
                    shipping: this._parseNumber(this.options.shippingAmount),
                    grandTotal: 0
                };

            this.element.find(this.options.itemRowSelector).each(function () {
                var row = $(this),
                    rowTotals;

                if (row.hasClass('turksab-ordereditor-item-removed')) {
                    return;
                }

                rowTotals = self._calculateRowTotal(row);
                totals.subtotal += rowTotals.rowSubtotal;
                totals.discount += rowTotals.rowDiscount;
            });

            totals.tax = this._calculateTax(totals.subtotal - totals.discount);
            totals.grandTotal = totals.subtotal - totals.discount + totals.tax + totals.shipping;

            this._updateDisplay(totals);
            this.element.trigger('totalsUpdated', [totals]);

            return totals;
        },

        /**
         * Calculate totals for a single item row
         * @param {jQuery} row
         * @returns {Object}
         * @private
         */
        _calculateRowTotal: function (row) {
            var price = this._parseNumber(row.find(this.options.priceInputSelector).val()),
                qty = this._parseNumber(row.find(this.options.qtyInputSelector).val()),
                discountInput = row.find(this.options.discountInputSelector),
                discount = discountInput.length ? this._parseNumber(discountInput.val()) : 0,
                rowSubtotal = price * qty,
                rowDiscount = discount;

            row.find(this.options.rowSubtotalSelector).text(
                this._formatCurrency(rowSubtotal)
            );

            return {
                rowSubtotal: rowSubtotal,
                rowDiscount: rowDiscount
            };
        },

        /**
         * Calculate tax amount
         * @param {number} taxableAmount
         * @returns {number}
         * @private
         */
        _calculateTax: function (taxableAmount) {
            var rate = this._parseNumber(this.options.taxRate);

            if (rate <= 0 || taxableAmount <= 0) {
                return 0;
            }

            return taxableAmount * (rate / 100);
        },

        /**
         * Update the display elements with calculated totals
         * @param {Object} totals
         * @private
         */
        _updateDisplay: function (totals) {
            this.element.find(this.options.subtotalSelector).text(
                this._formatCurrency(totals.subtotal)
            );
            this.element.find(this.options.discountTotalSelector).text(
                totals.discount > 0 ? '-' + this._formatCurrency(totals.discount) : this._formatCurrency(0)
            );
            this.element.find(this.options.taxTotalSelector).text(
                this._formatCurrency(totals.tax)
            );
            this.element.find(this.options.shippingTotalSelector).text(
                this._formatCurrency(totals.shipping)
            );
            this.element.find(this.options.grandTotalSelector).text(
                this._formatCurrency(totals.grandTotal)
            );
        },

        /**
         * Format a number as currency
         * @param {number} amount
         * @returns {string}
         * @private
         */
        _formatCurrency: function (amount) {
            return this.options.currencySymbol + this._roundNumber(amount).toFixed(this.options.precision);
        },

        /**
         * Parse a numeric value from input
         * @param {*} value
         * @returns {number}
         * @private
         */
        _parseNumber: function (value) {
            var parsed = parseFloat(value);

            return isNaN(parsed) ? 0 : parsed;
        },

        /**
         * Round a number to the configured precision
         * @param {number} value
         * @returns {number}
         * @private
         */
        _roundNumber: function (value) {
            var factor = Math.pow(10, this.options.precision);

            return Math.round(value * factor) / factor;
        },

        /**
         * Get current calculated totals without recalculating
         * @returns {Object}
         */
        getTotals: function () {
            return this.recalculate();
        },

        /**
         * Update the shipping amount and recalculate
         * @param {number} amount
         */
        setShippingAmount: function (amount) {
            this.options.shippingAmount = this._parseNumber(amount);
            this.recalculate();
        },

        /**
         * Update the tax rate and recalculate
         * @param {number} rate
         */
        setTaxRate: function (rate) {
            this.options.taxRate = this._parseNumber(rate);
            this.recalculate();
        }
    });

    return $.turksab.totalCalculator;
});
