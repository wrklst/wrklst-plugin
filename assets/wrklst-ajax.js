/**
 * WrkLst Plugin AJAX Handler
 */
(function($) {
    'use strict';

    window.WrkLstAjax = {
        /**
         * Tell the editor that a request failed, wherever they are — a WrkLst page or the media
         * modal: the loading spinner goes, a notice appears. Used when the caller handles no errors.
         */
        showError: function(message) {
            $('#show_animation, #wlexh_show_animation').remove();
            var $notice = $('#wrklst-ajax-error');
            if (!$notice.length) {
                $notice = $('<div id="wrklst-ajax-error" role="alert" title="Click to dismiss"></div>')
                    .css({ position: 'fixed', left: '50%', bottom: '30px', transform: 'translateX(-50%)', zIndex: 200000, maxWidth: '520px',
                           padding: '12px 16px', background: '#fff', borderLeft: '4px solid #d63638', boxShadow: '0 2px 12px rgba(0,0,0,.25)', cursor: 'pointer' })
                    .on('click', function() { $(this).remove(); })
                    .appendTo(document.body);
            }
            $notice.text('WrkLst: ' + (message || 'Unknown error'));
        },

        /**
         * Make AJAX request to WordPress
         */
        request: function(action, data, successCallback, errorCallback) {
            data = data || {};
            data.action = action;
            
            // Ensure ajaxurl is defined
            var ajax_url = typeof ajaxurl !== 'undefined' ? ajaxurl : 
                          (typeof wrklst_ajax !== 'undefined' && wrklst_ajax.ajax_url ? wrklst_ajax.ajax_url : 
                          '/wp-admin/admin-ajax.php');
            
            return $.ajax({
                url: ajax_url,
                type: 'POST',
                data: data,
                dataType: 'json',
                success: function(response) {
                    if (typeof response === 'object' && response.success) {
                        $('#wrklst-ajax-error').remove();
                        if (typeof successCallback === 'function') {
                            successCallback(response.data);
                        }
                    } else if (typeof response === 'object' && !response.success) {
                        if (typeof errorCallback === 'function') {
                            errorCallback(response.data || { message: 'Unknown error' });
                        } else {
                            console.error('WrkLst Ajax Error:', response.data || 'Unknown error');
                            window.WrkLstAjax.showError(response.data && response.data.message);
                        }
                    } else {
                        // Response is not JSON - likely HTML error
                        console.error('WrkLst Ajax Error: Invalid response format. Check for PHP errors.');
                        if (typeof errorCallback === 'function') {
                            errorCallback({ message: 'Invalid response format', response: response });
                        }
                    }
                },
                error: function(xhr, status, error) {
                    var errorMessage = error || 'Unknown error';
                    var responseText = '';
                    
                    try {
                        if (xhr.responseText) {
                            // Try to parse as JSON first
                            var jsonResponse = JSON.parse(xhr.responseText);
                            if (jsonResponse.data && jsonResponse.data.message) {
                                errorMessage = jsonResponse.data.message;
                            }
                        }
                    } catch(e) {
                        // Not JSON, probably HTML error
                        responseText = xhr.responseText;
                        if (responseText.indexOf('<') === 0) {
                            errorMessage = 'Server returned HTML instead of JSON. Check for PHP errors.';
                        }
                    }
                    
                    if (typeof errorCallback === 'function') {
                        errorCallback({ message: errorMessage, status: status, responseText: responseText });
                    } else {
                        console.error('WrkLst Ajax Error:', errorMessage);
                        if (responseText) {
                            console.error('Response:', responseText);
                        }
                        window.WrkLstAjax.showError(errorMessage);
                    }
                }
            });
        },

        /**
         * Get API credentials
         */
        getApiCredentials: function(callback) {
            this.request('wrklst_api_cred', {}, callback);
        },

        /**
         * Get inventories
         */
        getInventories: function(nonce, callback) {
            this.request('wrklst_get_inventories', {
                wpnonce: nonce
            }, callback);
        },

        /**
         * Get inventory items
         */
        getInventoryItems: function(params, callback) {
            this.request('wrklst_get_inv_items', params, callback);
        },

        /**
         * Get exhibitions list
         */
        getExhibitions: function(params, callback) {
            this.request('wrklst_get_exhibitions', params, callback);
        },

        /**
         * Get items for one exhibition (install images + artworks)
         */
        getExhibitionItems: function(params, callback) {
            this.request('wrklst_get_exhibition_items', params, callback);
        },

        /**
         * Upload image
         */
        uploadImage: function(params, callback) {
            this.request('wrklst_upload', params, callback);
        }
    };

})(jQuery);