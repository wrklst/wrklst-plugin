#!/bin/sh
# Behaviour snapshot of the plugin inside a throwaway WordPress: ./tests/run.sh /path/to/wordpress > snapshot.txt
# Run it on the old and on the new code and diff the two files. The WordPress must have this plugin active,
# as wp-content/plugins/wrklst-plugin; its options, posts and attachments are written to.
set -eu
WP_DIR=${1:?usage: tests/run.sh /path/to/wordpress}
HERE=$(cd "$(dirname "$0")" && pwd)
PORT=${PORT:-8899}
WP_BIN=$(command -v wp)
# error_reporting without deprecations: wp-cli's own PHP 8.5 notices would land in the snapshot
wp() { php -d error_reporting=24575 "$WP_BIN" --path="$WP_DIR" "$@" 2>/dev/null; }

echo "== custom post types off"
wp option delete wrklst_options >/dev/null || true
wp eval-file "$HERE/snapshot.php"

echo "== custom post types on"
wp option update wrklst_options '{"cptartist":1,"cptexhibition":1,"cptartfair":1}' --format=json >/dev/null
wp eval 'foreach (["wlartist","wlexhibition","wlartfair"] as $t) { $o = get_post_type_object($t); echo $t, " ", $o ? wp_json_encode([$o->labels, $o->rewrite, $o->rest_base, $o->menu_icon, get_all_post_type_supports($t), $o->capability_type, $o->has_archive, $o->taxonomies]) : "missing", "\n"; }'

# The webhook ends the request itself, so it is exercised over HTTP.
php -S "127.0.0.1:$PORT" -t "$WP_DIR" >/dev/null 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null' EXIT
sleep 1
URL="http://127.0.0.1:$PORT/?webhook-listener=wl-biography"
TOKEN=abcdefghijklmnopqrstuvwxyz0123456789
post() { curl -s -o /dev/stdout -w ' [%{http_code}]\n' -X POST -H 'Content-Type: application/json' --data "$1" "$URL" | tail -c 300; }
BIO='{"token":"'$TOKEN'","artist":{"id":77,"display":"Ada <b>L</b>"},"categories":[{"title":"Solo","items":[{"year_display":"2024","caption":"Show & <i>tell</i>","link":"https://example.org/a?b=1&c=2"},{"caption":"*[[DONOTESCAPE]]*<i>Raw</i><script>x</script>"}]}],"news":[{"display":"News","items":[{"year_display":"2025","caption":"Item"}]}]}'

echo "== webhook switched off"
wp option update wrklst_options '{"whapikey":"'$TOKEN'"}' --format=json >/dev/null
post "$BIO" | grep -c '<html' || true

echo "== webhook on"
wp option update wrklst_options '{"wlbiowebhook":1,"whapikey":"'$TOKEN'","musformatbio":"<h2>{{artist.display}}</h2>{{#categories}}<h3>{{title}}</h3>{{#items}}<p>{{year_display}} {{caption}}{{#link}} <a href=\"{{link}}\">Link</a>{{/link}}</p>{{/items}}{{/categories}}","musformatnews":"{{#news}}<b>{{display}}</b>{{#items}}<p>{{year_display}} {{caption}}</p>{{/items}}{{/news}}"}' --format=json >/dev/null
echo "empty body:";  post ''
echo "bad json:";    post '{'
echo "no token:";    post '{"artist":{"id":77}}'
echo "wrong token:"; post '{"token":"wrongwrongwrongwrongwrongwrongwrong","artist":{"id":77},"categories":[]}'
echo "no artist:";   post '{"token":"'$TOKEN'"}'
echo "bio:";         post "$BIO"
echo "bio again:";   post "$BIO"
wp eval 'foreach (get_posts(["post_type"=>"wlbiography","numberposts"=>-1,"orderby"=>"ID","order"=>"ASC"]) as $p) { echo wp_json_encode([$p->post_title, $p->post_name, $p->post_status, $p->post_content, get_post_meta($p->ID, "wl_biography_data", true)]), "\n"; }
echo do_shortcode("[wrklst_bio_content id=77]"), "\n", do_shortcode("[wrklst_bio_content newspage=1]"), "\n";'

echo "== a biography has no address of its own"
BIO_ID=$(wp eval 'echo get_posts(["post_type"=>"wlbiography","numberposts"=>1,"orderby"=>"ID","order"=>"ASC","fields"=>"ids"])[0];')
# The status alone says little: an address WordPress does not know shows the front page with a 200.
get() { body=$(curl -s -w '\n[%{http_code}]' "http://127.0.0.1:$PORT/$2"); echo "$1 $(echo "$body" | tail -n 1) shows the biography: $(echo "$body" | grep -c 'Solo<' | sed 's/^0$/no/; s/^[1-9][0-9]*$/yes/')"; }
get "single by id" "?p=$BIO_ID&post_type=wlbiography"
get "single by name" "?wlbiography=wrklst-ada-l-77"
get "archive" "?post_type=wlbiography"
get "rest list" "?rest_route=/wp/v2/wlbiography"
get "rest item" "?rest_route=/wp/v2/wlbiography/$BIO_ID"
wp eval 'echo "viewable: ", var_export(is_post_type_viewable("wlbiography"), true), ", in search: ", var_export(!get_post_type_object("wlbiography")->exclude_from_search, true), ", admin list: ", var_export(get_post_type_object("wlbiography")->show_ui, true), "\n";'

echo "== permalink rules are rebuilt once after an update"
wp eval 'update_option("wrklst_plugin_version", "0"); update_option("rewrite_rules", ["stale/?$" => "index.php"]);'
wp eval 'echo "first request: stale rules ", get_option("rewrite_rules") ? "KEPT" : "dropped", "\n";'
wp eval 'update_option("rewrite_rules", ["mine/?$" => "index.php"]);'
wp eval 'echo "later request: rules ", get_option("rewrite_rules") ? "kept" : "DROPPED", "\n"; delete_option("rewrite_rules");'

echo "== short webhook token is refused"
wp option update wrklst_options '{"wlbiowebhook":1,"whapikey":"short"}' --format=json >/dev/null
post '{"token":"short","artist":{"id":78,"display":"X"},"categories":[]}'

echo "== uninstall"
wp eval 'foreach (get_posts(["post_type"=>"wlbiography","numberposts"=>-1]) as $p) { wp_delete_post($p->ID, true); }
$id = wp_insert_post(["post_title"=>"u","post_status"=>"publish"]); update_post_meta($id, "wrklst_id", "1"); update_post_meta($id, "keep_me", "1");
define("WP_UNINSTALL_PLUGIN", true); include WP_PLUGIN_DIR . "/wrklst-plugin/uninstall.php";
wp_cache_flush(); echo wp_json_encode([get_option("wrklst_options"), get_post_meta($id, "wrklst_id", true), get_post_meta($id, "keep_me", true)]), "\n"; wp_delete_post($id, true);'

echo "== newsletter form"
wp eval-file "$HERE/newsletter.php"
