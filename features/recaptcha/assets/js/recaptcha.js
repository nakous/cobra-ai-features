(function($) {
    'use strict';

    // reCAPTCHA instances
    var recaptchas = [];

    // Initialize reCAPTCHA on all forms
    function initRecaptcha() {
        $('.cobra-recaptcha').each(function() {
            var $container = $(this);
            var formType = $container.data('form');

            if (cobraRecaptcha.version === 'v2') {
                var widgetId = grecaptcha.render($container[0], {
                    'sitekey': cobraRecaptcha.siteKey,
                    'theme': cobraRecaptcha.theme,
                    'size': cobraRecaptcha.size,
                    'callback': function(response) {
                        onRecaptchaSuccess($container, response);
                    },
                    'expired-callback': function() {
                        onRecaptchaExpired($container);
                    }
                });

                recaptchas.push({
                    widget: widgetId,
                    container: $container,
                    form: $container.closest('form')
                });
            }
        });

        // Disable submit buttons if configured
        if (cobraRecaptcha.disableSubmit) {
            disableSubmitButtons();
        }
    }

    // Handle successful verification
    function onRecaptchaSuccess($container, response) {
        var $form = $container.closest('form');
        
        if (cobraRecaptcha.disableSubmit) {
            $form.find('input[type="submit"], button[type="submit"]').prop('disabled', false);
        }
    }

    // Handle expired response
    function onRecaptchaExpired($container) {
        var $form = $container.closest('form');
        
        if (cobraRecaptcha.disableSubmit) {
            $form.find('input[type="submit"], button[type="submit"]').prop('disabled', true);
        }
    }

    // Disable submit buttons
    function disableSubmitButtons() {
        recaptchas.forEach(function(recaptcha) {
            recaptcha.form.find('input[type="submit"], button[type="submit"]').prop('disabled', true);
        });
    }

    /**
     * reCAPTCHA v3
     *
     * v3 has no widget: a token is requested when the form is submitted and sent
     * in a hidden "g-recaptcha-response" field. The action name (data-action on the
     * .cobra-recaptcha container) must match the one verified server-side.
     *
     * A single delegated listener on document (capture phase) runs before any
     * handler bound on the form itself (e.g. the AJAX contact form), so those
     * handlers see the token in the form data.
     */
    function initRecaptchaV3() {
        var pending = false;

        function getContainer(form) {
            return form.querySelector('.cobra-recaptcha[data-version="v3"]');
        }

        function setToken(form, token) {
            var input = form.querySelector('input[name="g-recaptcha-response"]');
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'g-recaptcha-response';
                form.appendChild(input);
            }
            input.value = token || '';
        }

        function resubmit(form, submitter) {
            form.setAttribute('data-cobra-recaptcha-ready', '1');
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter || undefined);
            } else if (submitter && typeof submitter.click === 'function') {
                submitter.click();
            } else {
                form.submit();
            }
        }

        document.addEventListener('submit', function(e) {
            var form = e.target;
            if (!form || form.nodeName !== 'FORM') {
                return;
            }

            var container = getContainer(form);
            if (!container) {
                return;
            }

            // Second pass (token already in the form): let the submission go through.
            // The flag is cleared so the next submission fetches a fresh token
            // (tokens are single-use and expire after 2 minutes).
            if (form.getAttribute('data-cobra-recaptcha-ready') === '1') {
                form.removeAttribute('data-cobra-recaptcha-ready');
                return;
            }

            // reCAPTCHA API not loaded (e.g. allowlisted IP): submit normally,
            // the server skips verification in that case.
            if (typeof grecaptcha === 'undefined' || typeof grecaptcha.execute !== 'function') {
                return;
            }

            e.preventDefault();
            e.stopImmediatePropagation();

            if (pending) {
                return;
            }
            pending = true;

            var submitter = e.submitter || null;
            var action = container.getAttribute('data-action') || container.getAttribute('data-form') || 'submit';

            grecaptcha.ready(function() {
                grecaptcha.execute(cobraRecaptcha.siteKey, { action: action }).then(function(token) {
                    setToken(form, token);
                    pending = false;
                    resubmit(form, submitter);
                }, function() {
                    // Could not get a token: submit anyway, the server will reject it with a clear message.
                    setToken(form, '');
                    pending = false;
                    resubmit(form, submitter);
                });
            });
        }, true);
    }

    // Initialize when reCAPTCHA API is loaded
    window.onRecaptchaLoaded = function() {
        initRecaptcha();
    };

    // Add callback to reCAPTCHA script
    $(function() {
        if (cobraRecaptcha.version === 'v3') {
            initRecaptchaV3();
            return;
        }

        if (typeof grecaptcha !== 'undefined') {
            grecaptcha.ready(function() {
                initRecaptcha();
            });
        }
    });

})(jQuery);