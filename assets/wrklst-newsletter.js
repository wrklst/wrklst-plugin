/**
 * The [wrklst_newsletter] form: posts a signup to this site, which hands it to WrkLst, and shows
 * the step that follows — the code from the confirmation email, or "check your inbox".
 *
 * Every word comes from WrkLst and goes into the page as text, never as HTML.
 */
(function () {
    'use strict';

    function fill(text, values) {
        return String(text || '').replace(/:(address|count)/g, function (match, key) {
            return values && values[key] != null ? values[key] : match;
        });
    }

    function el(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (name) {
            node.setAttribute(name, attrs[name]);
        });
        if (text != null) {
            node.textContent = text;
        }
        return node;
    }

    function post(url, body) {
        // No cookies: the endpoints are for visitors, and a logged-in editor is one here too.
        return fetch(url, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (data) {
                    return { status: response.status, data: data || {} };
                });
            })
            .catch(function () {
                return { status: 0, data: {} };
            });
    }

    function mount(box) {
        var config;
        try {
            config = JSON.parse(box.getAttribute('data-wl-nl'));
        } catch (e) {
            return;
        }
        var strings = config.strings || {};
        var form = box.querySelector('form');
        var message = box.querySelector('.wl-nl-message');
        var wording = box.querySelector('.wl-nl-wording');
        var page = location.origin + location.pathname;
        var sent = null; // the signup as posted, for "Send a new code"
        var busy = false;

        function say(node, text) {
            node.textContent = text || '';
        }

        function signup(body) {
            return post(config.signup, body).then(function (answer) {
                if (answer.status === 409 && answer.data.wording) {
                    config.hash = answer.data.wording.hash;
                    say(wording, strings.agree + ' ' + answer.data.wording.text);
                    wording.classList.add('wl-nl-changed');
                }
                return answer;
            });
        }

        function failure(answer) {
            if (answer.status === 409) {
                return strings.wording_changed || strings.errors;
            }
            if (answer.status === 429) {
                return strings.too_many;
            }
            if (answer.status === 422) {
                return answer.data.message || strings.errors;
            }
            return strings.check_failed || strings.errors;
        }

        // The end of a step: a heading and a sentence instead of the form.
        function done(title, text) {
            var step = el('div', { 'class': 'wl-nl-step' });
            var heading = el('p', { 'class': 'wl-nl-title', tabindex: '-1' }, title);
            step.appendChild(heading);
            step.appendChild(el('p', { 'class': 'wl-nl-text' }, text));
            box.replaceChildren(step);
            heading.focus();
        }

        function codeStep(ref, address) {
            var step = el('form', { 'class': 'wl-nl-form wl-nl-step', novalidate: '' });
            var heading = el('p', { 'class': 'wl-nl-title', tabindex: '-1' }, strings.code_title);
            var id = box.id + '-code';
            var field = el('p', { 'class': 'wl-nl-field' });
            var input = el('input', { 'class': 'wl-nl-input wl-nl-code', type: 'text', id: id, name: 'code', inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '20', 'aria-describedby': id + '-msg' });
            var note = el('p', { 'class': 'wl-nl-message', id: id + '-msg', role: 'status', 'aria-live': 'polite' });
            var resend = el('button', { 'class': 'wl-nl-link', type: 'button' }, strings.code_resend);

            field.appendChild(el('label', { 'class': 'wl-nl-label', 'for': id }, strings.code_label));
            field.appendChild(input);
            step.appendChild(heading);
            step.appendChild(el('p', { 'class': 'wl-nl-text' }, fill(strings.code_text, { address: address })));
            step.appendChild(field);
            step.appendChild(el('button', { 'class': 'wl-nl-button', type: 'submit' }, strings.code_submit));
            step.appendChild(note);
            step.appendChild(resend);
            step.appendChild(el('p', { 'class': 'wl-nl-hint' }, strings.code_link_hint));
            box.replaceChildren(step);
            heading.focus();

            step.addEventListener('submit', function (event) {
                event.preventDefault();
                if (busy || !input.value.trim()) {
                    return;
                }
                busy = true;
                post(config.code, { ref: ref, code: input.value, page: page }).then(function (answer) {
                    busy = false;
                    var status = answer.data.status;
                    if (status === 'confirmed') {
                        done(strings.subscribed_title, strings.subscribed_text);
                        return;
                    }
                    input.setAttribute('aria-invalid', 'true');
                    if (status === 'wrong') {
                        say(note, fill(strings.code_wrong, { count: answer.data.tries_left }));
                    } else if (status === 'dead') {
                        say(note, strings.code_dead);
                    } else {
                        say(note, failure(answer));
                    }
                    input.focus();
                });
            });

            // WrkLst has no "send again" for a website: the signup is simply made once more.
            resend.addEventListener('click', function () {
                if (busy) {
                    return;
                }
                busy = true;
                sent.text_hash = config.hash;
                signup(sent).then(function (answer) {
                    busy = false;
                    if (answer.status === 200 && answer.data.ref) {
                        ref = answer.data.ref;
                        input.value = '';
                        input.removeAttribute('aria-invalid');
                        say(note, fill(strings.code_resent, { address: address }));
                        input.focus();
                    } else {
                        say(note, answer.status === 429 ? (strings.code_resend_limit || strings.too_many) : failure(answer));
                    }
                });
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (busy) {
                return;
            }
            var email = form.elements.email.value.trim();
            var topics = Array.prototype.map.call(form.querySelectorAll('input[name="topics"]:checked'), function (input) {
                return input.value;
            });
            if (!email || !form.elements.email.checkValidity()) {
                say(message, strings.errors);
                form.elements.email.focus();
                return;
            }
            if (form.querySelector('input[name="topics"]') && !topics.length) {
                say(message, strings.choose_topic || strings.errors);
                return;
            }

            busy = true;
            say(message, '');
            sent = {
                email: email,
                first_name: form.elements.first_name ? form.elements.first_name.value : '',
                last_name: form.elements.last_name ? form.elements.last_name.value : '',
                topics: topics,
                lang: config.lang,
                text_hash: config.hash,
                website: form.elements.website.value,
                page: page
            };
            signup(sent).then(function (answer) {
                busy = false;
                if (answer.status !== 200) {
                    say(message, failure(answer));
                    if (answer.status === 409) {
                        wording.focus();
                    }
                    return;
                }
                var address = answer.data.masked_email || email;
                if (answer.data.status === 'code_sent' && answer.data.ref) {
                    codeStep(answer.data.ref, address);
                } else {
                    done(strings.inbox_title, fill(strings.inbox_text, { address: address }));
                }
            });
        });
    }

    function mountAll() {
        Array.prototype.forEach.call(document.querySelectorAll('.wl-nl[data-wl-nl]'), mount);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountAll);
    } else {
        mountAll();
    }
})();
