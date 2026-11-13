<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The plugin's one option row, `wrklst_options`, and the values it falls back to.
 */
final class Options
{
    const NAME = 'wrklst_options';

    const IMAGE_FORMATS = ['jpg', 'webp'];

    const BIO_TEMPLATE = '<p><span class="wl-bio-header" style="color: #000000; text-transform: uppercase;"><strong>{{artist.display}}</strong></span></p>
{{#categories}}
{{#title}}
<p><span class="wl-bio-header" style="color: #000000;text-transform: uppercase;"><strong>{{title}}</strong></span></p>
{{/title}}
<dl class="artist-biography">
{{#items}}
<dt class="wl-bio-year">{{#year_display}}{{year_display}}{{/year_display}}</dt>
<dd class="wl-bio-caption">{{caption}}{{#link}} (<a href="{{link}}" target="_blank">Link</a>){{/link}}</dd>
{{/items}}
</dl>
{{/categories}}';

    // The empty paragraph holds a no-break space (U+00A0), as it always has.
    const NEWS_TEMPLATE = '{{#news}}
<p><span style="color: #000000;"><strong>{{display}}</strong></span></p>
{{#items}}
{{#year_display}}
<p style="text-align: right;"><strong>{{year_display}}</strong></p>{{/year_display}}
<p>{{caption}}{{#link}} (<a href="{{link}}" target="_blank">Link</a>){{/link}}</p>
{{/items}}
<p> </p>
{{/news}}';

    /** @return array<string, mixed> */
    public static function all()
    {
        $options = get_option(self::NAME);

        return is_array($options) ? $options : [];
    }

    /** One value, or `$default` while it was never saved. */
    public static function get($key, $default = '')
    {
        $options = self::all();

        return isset($options[$key]) ? $options[$key] : $default;
    }

    public static function image_format()
    {
        $format = self::get('imageformat', 'jpg');

        return in_array($format, self::IMAGE_FORMATS, true) ? $format : 'jpg';
    }
}
