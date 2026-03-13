/**
 * SelfHosted SMS Admin JavaScript
 *
 * @package ApiToSMS
 */

(function($) {
    'use strict';

    var SHSMS = {
        init: function() {
            this.initTabs();
            this.initTestConnection();
            this.initResetTemplates();
            this.initSendForm();
            this.initCharCounter();
        },

        /**
         * Initialize tab navigation
         */
        initTabs: function() {
            $('.shsms-tabs .nav-tab').on('click', function(e) {
                e.preventDefault();

                var $tab = $(this);
                var target = $tab.attr('href');

                // Update active tab
                $('.shsms-tabs .nav-tab').removeClass('nav-tab-active');
                $tab.addClass('nav-tab-active');

                // Show target content
                $('.shsms-tab-content').hide();
                $(target).show();
            });
        },

        /**
         * Initialize test connection button
         */
        initTestConnection: function() {
            $('#shsms-test-connection').on('click', function() {
                var $btn = $(this);
                var $result = $('#shsms-test-result');
                var token = $('#shsms_api_token').val();

                if (!token) {
                    $result.removeClass('success').addClass('error')
                        .text(shsmsAdmin.i18n.enterToken);
                    return;
                }

                $btn.prop('disabled', true);
                $result.removeClass('success error').text(shsmsAdmin.i18n.testing);

                $.post(shsmsAdmin.ajaxUrl, {
                    action: 'shsms_test_connection',
                    nonce: shsmsAdmin.nonce,
                    token: token
                }, function(response) {
                    $btn.prop('disabled', false);

                    if (response.success) {
                        $result.removeClass('error').addClass('success')
                            .text(shsmsAdmin.i18n.success);
                    } else {
                        $result.removeClass('success').addClass('error')
                            .text(shsmsAdmin.i18n.failed + ' ' + response.data.message);
                    }
                }).fail(function() {
                    $btn.prop('disabled', false);
                    $result.removeClass('success').addClass('error')
                        .text(shsmsAdmin.i18n.failed + ' ' + shsmsAdmin.i18n.connError);
                });
            });
        },

        /**
         * Initialize reset templates button
         */
        initResetTemplates: function() {
            $('#shsms-reset-templates').on('click', function() {
                var $btn = $(this);
                var $result = $('#shsms-reset-result');

                if (!confirm(shsmsAdmin.i18n.confirmReset)) {
                    return;
                }

                $btn.prop('disabled', true);
                $result.removeClass('success error').text(shsmsAdmin.i18n.resetting);

                $.post(shsmsAdmin.ajaxUrl, {
                    action: 'shsms_get_default_templates',
                    nonce: shsmsAdmin.nonce
                }, function(response) {
                    $btn.prop('disabled', false);

                    if (response.success) {
                        // Update each textarea with the default value
                        $.each(response.data.templates, function(status, template) {
                            var $textarea = $('textarea[name="shsms_message_templates[' + status + ']"]');
                            if ($textarea.length) {
                                $textarea.val(template);
                            }
                        });

                        $result.removeClass('error').addClass('success')
                            .text(shsmsAdmin.i18n.resetSuccess);
                    } else {
                        $result.removeClass('success').addClass('error')
                            .text(shsmsAdmin.i18n.resetFailed);
                    }
                }).fail(function() {
                    $btn.prop('disabled', false);
                    $result.removeClass('success').addClass('error')
                        .text(shsmsAdmin.i18n.resetFailed);
                });
            });
        },

        /**
         * Initialize send SMS form
         */
        initSendForm: function() {
            $('#shsms-send-form').on('submit', function(e) {
                e.preventDefault();

                var $form = $(this);
                var $btn = $form.find('button[type="submit"]');
                var $status = $('#shsms-send-status');
                var phone = $('#shsms-phone').val();
                var message = $('#shsms-message').val();

                if (!phone || !message) {
                    $status.removeClass('success').addClass('error')
                        .text(shsmsAdmin.i18n.enterPhone);
                    return;
                }

                $btn.prop('disabled', true);
                $status.removeClass('success error').text(shsmsAdmin.i18n.sending);

                $.post(shsmsAdmin.ajaxUrl, {
                    action: 'shsms_send_test_sms',
                    nonce: shsmsAdmin.nonce,
                    phone: phone,
                    message: message
                }, function(response) {
                    $btn.prop('disabled', false);

                    if (response.success) {
                        $status.removeClass('error').addClass('success')
                            .text(shsmsAdmin.i18n.sent);
                        $('#shsms-message').val('');
                        SHSMS.updateCharCounter();
                    } else {
                        $status.removeClass('success').addClass('error')
                            .text(shsmsAdmin.i18n.sendFailed + ' ' + response.data.message);
                    }
                }).fail(function() {
                    $btn.prop('disabled', false);
                    $status.removeClass('success').addClass('error')
                        .text(shsmsAdmin.i18n.sendFailed + ' ' + shsmsAdmin.i18n.connError);
                });
            });
        },

        /**
         * Initialize character counter
         */
        initCharCounter: function() {
            var $message = $('#shsms-message');
            var $counter = $('#shsms-char-count');

            if (!$message.length || !$counter.length) {
                return;
            }

            $message.on('input', function() {
                SHSMS.updateCharCounter();
            });

            this.updateCharCounter();
        },

        /**
         * Update character counter
         */
        updateCharCounter: function() {
            var $message = $('#shsms-message');
            var $counter = $('#shsms-char-count');

            if ($message.length && $counter.length) {
                $counter.text($message.val().length);
            }
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        SHSMS.init();
    });

})(jQuery);
