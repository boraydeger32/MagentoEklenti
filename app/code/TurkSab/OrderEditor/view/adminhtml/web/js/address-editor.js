/**
 * TurkSab OrderEditor - Address Editor
 *
 * Handles address form interactions including copy billing to shipping,
 * field validation, and country/region dynamic loading.
 */
define([
    'jquery',
    'mage/translate',
    'jquery/ui'
], function ($, $t) {
    'use strict';

    $.widget('turksab.addressEditor', {
        options: {
            billingFieldsetSelector: '.turksab-ordereditor-billing-address',
            shippingFieldsetSelector: '.turksab-ordereditor-shipping-address',
            requiredFields: [
                'firstname',
                'lastname',
                'street',
                'city',
                'postcode',
                'country_id',
                'telephone'
            ]
        },

        /** @private */
        _create: function () {
            this._storeOriginalValues();
            this._bindEvents();
        },

        /**
         * Store original field values for change detection
         * @private
         */
        _storeOriginalValues: function () {
            this.element.find('input, select').each(function () {
                $(this).data('original-value', $(this).val());
            });
        },

        /**
         * Bind address form events
         * @private
         */
        _bindEvents: function () {
            var self = this;

            this.element.on('click', '.turksab-ordereditor-copy-billing', function (e) {
                e.preventDefault();
                self.copyBillingToShipping();
            });

            this.element.on('change', 'input, select', function () {
                self._onFieldChange($(this));
            });

            this.element.on('blur', 'input', function () {
                self._validateField($(this));
            });
        },

        /**
         * Handle field change - highlight modified fields
         * @param {jQuery} field
         * @private
         */
        _onFieldChange: function (field) {
            var originalValue = field.data('original-value') || '',
                currentValue = field.val() || '';

            if (originalValue !== currentValue) {
                field.addClass('turksab-ordereditor-field-changed');
            } else {
                field.removeClass('turksab-ordereditor-field-changed');
            }
        },

        /**
         * Copy billing address fields to shipping address
         */
        copyBillingToShipping: function () {
            var self = this,
                billingFieldset = this.element.find(this.options.billingFieldsetSelector),
                shippingFieldset = this.element.find(this.options.shippingFieldsetSelector);

            if (!shippingFieldset.length) {
                return;
            }

            var fieldMap = [
                'firstname', 'lastname', 'company', 'street',
                'city', 'region', 'postcode', 'country_id', 'telephone'
            ];

            $.each(fieldMap, function (index, fieldName) {
                var billingInput = billingFieldset.find('[name="billing_address[' + fieldName + ']"]'),
                    shippingInput = shippingFieldset.find('[name="shipping_address[' + fieldName + ']"]');

                if (billingInput.length && shippingInput.length) {
                    shippingInput.val(billingInput.val());
                    self._onFieldChange(shippingInput);
                }
            });
        },

        /**
         * Validate a single field
         * @param {jQuery} field
         * @returns {boolean}
         * @private
         */
        _validateField: function (field) {
            var name = field.attr('name') || '',
                value = $.trim(field.val()),
                fieldName = this._extractFieldName(name),
                isRequired = this.options.requiredFields.indexOf(fieldName) > -1;

            this._clearFieldError(field);

            if (isRequired && !value) {
                this._showFieldError(field, $t('This is a required field.'));
                return false;
            }

            if (fieldName === 'telephone' && value) {
                if (!/^[\d\s\-+().]+$/.test(value)) {
                    this._showFieldError(field, $t('Please enter a valid phone number.'));
                    return false;
                }
            }

            if (fieldName === 'postcode' && value) {
                if (value.length < 3 || value.length > 10) {
                    this._showFieldError(field, $t('Please enter a valid postal code.'));
                    return false;
                }
            }

            return true;
        },

        /**
         * Validate all address fields
         * @returns {boolean}
         */
        validate: function () {
            var self = this,
                isValid = true;

            this.element.find('input, select').each(function () {
                if (!self._validateField($(this))) {
                    isValid = false;
                }
            });

            return isValid;
        },

        /**
         * Extract field name from input name attribute
         * @param {string} name - e.g. "billing_address[firstname]"
         * @returns {string} - e.g. "firstname"
         * @private
         */
        _extractFieldName: function (name) {
            var match = name.match(/\[(\w+)\]$/);

            return match ? match[1] : name;
        },

        /**
         * Show field-level error
         * @param {jQuery} field
         * @param {string} message
         * @private
         */
        _showFieldError: function (field, message) {
            this._clearFieldError(field);
            field.addClass('admin__control-text--error');
            field.closest('.admin__field-control').append(
                '<label class="admin__field-error turksab-ordereditor-field-error">' + message + '</label>'
            );
        },

        /**
         * Clear field-level error
         * @param {jQuery} field
         * @private
         */
        _clearFieldError: function (field) {
            field.removeClass('admin__control-text--error');
            field.closest('.admin__field-control')
                .find('.turksab-ordereditor-field-error')
                .remove();
        },

        /**
         * Check if any address fields have been modified
         * @returns {boolean}
         */
        hasChanges: function () {
            var changed = false;

            this.element.find('input, select').each(function () {
                if ($(this).data('original-value') !== $(this).val()) {
                    changed = true;
                    return false; // break
                }
            });

            return changed;
        },

        /**
         * Get address data as object
         * @param {string} type - "billing" or "shipping"
         * @returns {Object}
         */
        getAddressData: function (type) {
            var prefix = type + '_address',
                data = {};

            this.element.find('[name^="' + prefix + '"]').each(function () {
                var name = $(this).attr('name'),
                    fieldName = name.replace(prefix + '[', '').replace(']', '');

                data[fieldName] = $(this).val();
            });

            return data;
        }
    });

    return $.turksab.addressEditor;
});
