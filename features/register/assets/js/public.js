/**
 * Forms of the register module: field errors, password strength and match, availability checks,
 * password visibility, account tabs and choice cards.
 */
(function ($) {
    'use strict';

    var config = window.cobraAIRegister || {};
    var T = config.i18n || {};
    var MIN_LENGTH = 8;
    var FIELDS = 'input:not([type="hidden"]):not([type="submit"]):not([type="radio"]):not([type="file"]), select, textarea';

    /* ---------- Field errors ---------- */

    function row($field) {
        var $row = $field.closest('.cobra-form-row');
        return $row.length ? $row : $field.parent();
    }

    function setError($field, message) {
        var $row = row($field);
        $row.addClass('has-error').children('.cobra-form-error').remove();
        $row.children('.availability-feedback, .password-match-feedback').remove();
        $row.append($('<span class="cobra-form-error" role="alert"></span>').text(message));
        $field.attr('aria-invalid', 'true');
    }

    function clearError($field) {
        var $row = row($field);
        $row.removeClass('has-error').children('.cobra-form-error').remove();
        $field.removeAttr('aria-invalid');
    }

    /** What the new password lacks, as the server rule: length, one letter, one number. */
    function missingFromPassword(password) {
        var missing = [];
        if (password.length < MIN_LENGTH) {
            missing.push(T.passwordTooShort);
        }
        if (!/\p{L}/u.test(password)) {
            missing.push(T.passwordNeedsLetter);
        }
        if (!/[0-9]/.test(password)) {
            missing.push(T.passwordNeedsNumber);
        }
        return missing;
    }

    /** Why a field is refused, or an empty string. */
    function problem(field) {
        var $field = $(field);
        var value = field.type === 'password' ? field.value : $.trim(field.value || '');

        if (field.disabled || field.readOnly) {
            return '';
        }
        if (field.required && (field.type === 'checkbox' ? !field.checked : value === '')) {
            return field.type === 'checkbox' ? T.checkRequired : T.fieldRequired;
        }
        if (value === '') {
            return '';
        }
        if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
            return T.invalidEmail;
        }
        if (field.getAttribute('pattern') && !new RegExp('^(?:' + field.getAttribute('pattern') + ')$').test(value)) {
            return field.getAttribute('title') || T.invalidFormat;
        }
        if ($field.is('[data-cobra-new-password]')) {
            var missing = missingFromPassword(field.value);
            if (missing.length) {
                return T.passwordTooWeak + ' : ' + missing.join(', ');
            }
        }
        var other = $field.attr('data-cobra-confirm');
        if (other && field.value !== $(field.form).find(other).val()) {
            return T.passwordsMismatch;
        }
        return '';
    }

    function check(field) {
        var message = problem(field);
        if (message) {
            setError($(field), message);
        } else {
            clearError($(field));
        }
        return !message;
    }

    /* ---------- Password strength and match ---------- */

    function updateStrength(field) {
        var password = field.value;
        var $meter = row($(field)).find('.password-strength-meter');
        var score = 0;

        if (password) {
            score = [password.length >= MIN_LENGTH, /\p{Ll}/u.test(password), /\p{Lu}/u.test(password),
                /[0-9]/.test(password), /[^\p{L}0-9]/u.test(password)].filter(Boolean).length;
        }

        var colors = ['#b32d2e', '#b32d2e', '#b32d2e', '#b7791f', '#2e8540', '#1e7e34'];
        var labels = ['', T.veryWeak, T.weak, T.medium, T.strong, T.veryStrong];
        $meter.find('.strength-bar').css({ width: (score * 20) + '%', backgroundColor: colors[score] });
        $meter.find('.strength-text').text(labels[score] || '').css('color', colors[score]);

        // Checklist of the reset page
        var $form = $(field.form).parent();
        $form.find('.requirement[data-requirement="length"]').toggleClass('met', password.length >= MIN_LENGTH);
        $form.find('.requirement[data-requirement="letter"]').toggleClass('met', /\p{L}/u.test(password));
        $form.find('.requirement[data-requirement="number"]').toggleClass('met', /[0-9]/.test(password));
    }

    /** Message under the confirmation field, kept up to date whichever of the two fields changes. */
    function updateMatch(form) {
        $(form).find('[data-cobra-confirm]').each(function () {
            var $confirm = $(this);
            var $row = row($confirm);
            $row.children('.password-match-feedback').remove();
            clearError($confirm);
            if (!this.value) {
                return;
            }
            var same = this.value === $(form).find($confirm.attr('data-cobra-confirm')).val();
            $row.append($('<span class="password-match-feedback" role="status"></span>')
                .addClass(same ? 'success' : 'error')
                .text(same ? T.passwordsMatch : T.passwordsMismatch));
        });
    }

    /* ---------- Availability of the user name and email address ---------- */

    function checkAvailability(type, field) {
        var $field = $(field);
        var value = $.trim(field.value);
        row($field).children('.availability-feedback').remove();

        // The format is checked first: a refused value is never announced as available.
        if (!value || !check(field)) {
            return;
        }
        $field.addClass('checking');
        $.post(config.ajax_url, { action: 'cobra_check_availability', nonce: config.nonce, type: type, value: value })
            .done(function (response) {
                if ($.trim(field.value) !== value) {
                    return;
                }
                if (response.success) {
                    row($field).append($('<span class="availability-feedback success" role="status"></span>').text(T.available));
                } else {
                    setError($field, response.data.message);
                }
            })
            .fail(function () {
                row($field).append($('<span class="availability-feedback error" role="status"></span>').text(T.checkFailed));
            })
            .always(function () {
                $field.removeClass('checking');
            });
    }

    /* ---------- Submission ---------- */

    // Capture on window: runs before reCAPTCHA and before the other handlers of the page.
    window.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !$(form).is('form.cobra-form[data-cobra-validate]')) {
            return;
        }
        var invalid = $(form).find(FIELDS).filter(function () {
            return !check(this);
        });
        var $button = $(form).find('button[type="submit"]');
        if (invalid.length) {
            event.preventDefault();
            event.stopImmediatePropagation();
            $button.removeClass('loading');
            invalid.first().trigger('focus');
            return;
        }
        $button.addClass('loading');
    }, true);

    $(function () {
        // Errors are shown under the fields instead of the browser bubbles.
        $('form.cobra-form').not('.cobra-contact-form').attr({ novalidate: 'novalidate', 'data-cobra-validate': '1' });

        // Coming back with the browser button must not leave a spinning button.
        $(window).on('pageshow', function () {
            $('.cobra-button.loading').removeClass('loading');
        });

        $(document)
            .on('input change', 'form[data-cobra-validate] :input', function () {
                if ($(this).is('[data-cobra-new-password]')) {
                    updateStrength(this);
                }
                if ($(this).is('[data-cobra-new-password], [data-cobra-confirm]')) {
                    updateMatch(this.form);
                }
                if (row($(this)).hasClass('has-error') && !$(this).is('[data-cobra-confirm]')) {
                    check(this);
                }
            })
            .on('input', '#cobra-register-form #username, #cobra-register-form #email', function () {
                row($(this)).children('.availability-feedback').remove();
            })
            .on('blur', '#cobra-register-form #username', function () {
                checkAvailability('username', this);
            })
            .on('blur', '#cobra-register-form #email', function () {
                checkAvailability('email', this);
            });

        $(document).on('click', '.toggle-password', function () {
            var $button = $(this);
            var $input = $button.parent().find('input');
            var show = $input.attr('type') === 'password';
            $input.attr('type', show ? 'text' : 'password');
            $button.find('.cobra-ai-eye').toggleClass('is-visible', show);
            $button.attr({ 'aria-label': show ? T.hidePassword : T.showPassword, 'aria-pressed': show ? 'true' : 'false' });
        });

        // Choice cards: clicking the selected card removes the choice.
        $('.cobra-choice-card input').each(function () {
            this.dataset.was = this.checked ? '1' : '';
        }).on('click', function () {
            var $group = $(this.form).find('input[type="radio"][name="' + this.name + '"]');
            if (this.dataset.was === '1') {
                this.checked = false;
            }
            var checked = this.checked;
            $group.each(function () {
                this.dataset.was = '';
            });
            this.dataset.was = checked ? '1' : '';
        });

        // Account tabs
        var $tabs = $('.cobra-account-wrapper .cobra-tabs a');
        $tabs.on('click', function (event) {
            event.preventDefault();
            var tab = $(this).data('tab');
            $tabs.removeClass('active');
            $(this).addClass('active');
            $('.cobra-account-wrapper .cobra-tab-content').removeClass('active');
            $('#' + tab + '-content').addClass('active');
            // On a small screen the tabs scroll sideways: the chosen one stays visible.
            var list = this.closest('.cobra-tabs');
            if (list) {
                list.scrollLeft += this.getBoundingClientRect().left - list.getBoundingClientRect().left - (list.clientWidth - this.offsetWidth) / 2;
            }
            history.replaceState(null, '', $(this).attr('href'));
        });
        if (window.location.hash) {
            $tabs.filter(function () {
                return $(this).attr('href') === window.location.hash;
            }).trigger('click');
        }

        // Profile picture
        $('#avatar').on('change', function () {
            var file = this.files && this.files[0];
            if (file) {
                var reader = new FileReader();
                reader.onload = function (e) {
                    $('.cobra-avatar-preview img').attr('src', e.target.result);
                };
                reader.readAsDataURL(file);
            }
        });
        $('input[name="remove_avatar"]').on('change', function () {
            $('#avatar').prop('disabled', this.checked);
        });
    });
})(jQuery);
