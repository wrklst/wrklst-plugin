<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The optional post types Artist, Exhibition and Art Fair, each switched on in the settings.
 */
final class PostTypes
{
    public function register()
    {
        add_action('init', [$this, 'register_post_types']);
    }

    public function register_post_types()
    {
        foreach ($this->types() as $post_type => $type) {
            // Never saved counts as off, as it always has: a post type only appears once the settings were saved.
            if (!Options::get($type['option'])) {
                continue;
            }

            register_post_type($post_type, [
                'label' => $type['label'],
                'description' => $type['description'],
                'labels' => $type['labels'] + [
                    'add_new' => __('Add New', 'wrklst-plugin'),
                    'not_found' => __('Not found', 'wrklst-plugin'),
                    'not_found_in_trash' => __('Not found in Trash', 'wrklst-plugin'),
                    'featured_image' => __('Featured Image', 'wrklst-plugin'),
                    'set_featured_image' => __('Set featured image', 'wrklst-plugin'),
                    'remove_featured_image' => __('Remove featured image', 'wrklst-plugin'),
                    'use_featured_image' => __('Use as featured image', 'wrklst-plugin'),
                ],
                'supports' => $type['supports'],
                'taxonomies' => ['topic'],
                'hierarchical' => false,
                'public' => true,
                'show_ui' => true,
                'show_in_menu' => true,
                'menu_position' => 20,
                'menu_icon' => $type['icon'],
                'show_in_admin_bar' => true,
                'show_in_nav_menus' => true,
                'can_export' => true,
                'has_archive' => true,
                'exclude_from_search' => false,
                'publicly_queryable' => true,
                'capability_type' => 'page',
                'show_in_rest' => true,
                'rest_base' => $type['base'],
                'rewrite' => ['slug' => $type['base']],
            ]);
        }
    }

    /**
     * What differs between the three. The labels are whole sentences per type, so each can be translated as one.
     *
     * @return array<string, array<string, mixed>>
     */
    private function types()
    {
        return [
            'wlartist' => [
                'option' => 'cptartist',
                'label' => __('Artist', 'wrklst-plugin'),
                'description' => __('An Artist', 'wrklst-plugin'),
                'base' => 'artists',
                'icon' => 'dashicons-admin-users',
                'supports' => ['title', 'revisions', 'thumbnail'],
                'labels' => [
                    'name' => __('Artists', 'wrklst-plugin'),
                    'singular_name' => __('Artist', 'wrklst-plugin'),
                    'menu_name' => __('Artists', 'wrklst-plugin'),
                    'name_admin_bar' => __('Artists', 'wrklst-plugin'),
                    'archives' => __('Artist Archives', 'wrklst-plugin'),
                    'attributes' => __('Artist Attributes', 'wrklst-plugin'),
                    'parent_item_colon' => __('Parent Artist:', 'wrklst-plugin'),
                    'all_items' => __('All Artists', 'wrklst-plugin'),
                    'add_new_item' => __('Add New Artist', 'wrklst-plugin'),
                    'new_item' => __('New Artist', 'wrklst-plugin'),
                    'edit_item' => __('Edit Artist', 'wrklst-plugin'),
                    'update_item' => __('Update Artist', 'wrklst-plugin'),
                    'view_item' => __('View Artist', 'wrklst-plugin'),
                    'view_items' => __('View Artists', 'wrklst-plugin'),
                    'search_items' => __('Search Artist', 'wrklst-plugin'),
                    'insert_into_item' => __('Insert into Artist', 'wrklst-plugin'),
                    'uploaded_to_this_item' => __('Uploaded to this Artist', 'wrklst-plugin'),
                    'items_list' => __('Artists list', 'wrklst-plugin'),
                    'items_list_navigation' => __('Artists list navigation', 'wrklst-plugin'),
                    'filter_items_list' => __('Filter Artists list', 'wrklst-plugin'),
                ],
            ],
            'wlexhibition' => [
                'option' => 'cptexhibition',
                'label' => __('Exhibition', 'wrklst-plugin'),
                'description' => __('An Exhibition', 'wrklst-plugin'),
                'base' => 'exhibitions',
                'icon' => 'dashicons-art',
                'supports' => ['title', 'editor', 'revisions', 'thumbnail', 'page-attributes'],
                'labels' => [
                    'name' => __('Exhibitions', 'wrklst-plugin'),
                    'singular_name' => __('Exhibition', 'wrklst-plugin'),
                    'menu_name' => __('Exhibitions', 'wrklst-plugin'),
                    'name_admin_bar' => __('Exhibitions', 'wrklst-plugin'),
                    'archives' => __('Exhibition Archives', 'wrklst-plugin'),
                    'attributes' => __('Exhibition Attributes', 'wrklst-plugin'),
                    'parent_item_colon' => __('Parent Exhibition:', 'wrklst-plugin'),
                    'all_items' => __('All Exhibitions', 'wrklst-plugin'),
                    'add_new_item' => __('Add New Exhibition', 'wrklst-plugin'),
                    'new_item' => __('New Exhibition', 'wrklst-plugin'),
                    'edit_item' => __('Edit Exhibition', 'wrklst-plugin'),
                    'update_item' => __('Update Exhibition', 'wrklst-plugin'),
                    'view_item' => __('View Exhibition', 'wrklst-plugin'),
                    'view_items' => __('View Exhibitions', 'wrklst-plugin'),
                    'search_items' => __('Search Exhibition', 'wrklst-plugin'),
                    'insert_into_item' => __('Insert into Exhibition', 'wrklst-plugin'),
                    'uploaded_to_this_item' => __('Uploaded to this Exhibition', 'wrklst-plugin'),
                    'items_list' => __('Exhibitions list', 'wrklst-plugin'),
                    'items_list_navigation' => __('Exhibitions list navigation', 'wrklst-plugin'),
                    'filter_items_list' => __('Filter Exhibitions list', 'wrklst-plugin'),
                ],
            ],
            'wlartfair' => [
                'option' => 'cptartfair',
                'label' => __('Art Fair', 'wrklst-plugin'),
                'description' => __('An Art Fair', 'wrklst-plugin'),
                'base' => 'art-fairs',
                'icon' => 'dashicons-tickets-alt',
                'supports' => ['title', 'editor', 'revisions', 'thumbnail', 'page-attributes'],
                'labels' => [
                    'name' => __('Art Fairs', 'wrklst-plugin'),
                    'singular_name' => __('Art Fair', 'wrklst-plugin'),
                    'menu_name' => __('Art Fairs', 'wrklst-plugin'),
                    'name_admin_bar' => __('Art Fairs', 'wrklst-plugin'),
                    'archives' => __('Art Fair Archives', 'wrklst-plugin'),
                    'attributes' => __('Art Fair Attributes', 'wrklst-plugin'),
                    'parent_item_colon' => __('Parent Art Fair:', 'wrklst-plugin'),
                    'all_items' => __('All Art Fairs', 'wrklst-plugin'),
                    'add_new_item' => __('Add New Art Fair', 'wrklst-plugin'),
                    'new_item' => __('New Art Fair', 'wrklst-plugin'),
                    'edit_item' => __('Edit Art Fair', 'wrklst-plugin'),
                    'update_item' => __('Update Art Fair', 'wrklst-plugin'),
                    'view_item' => __('View Art Fair', 'wrklst-plugin'),
                    'view_items' => __('View Art Fairs', 'wrklst-plugin'),
                    'search_items' => __('Search Art Fair', 'wrklst-plugin'),
                    'insert_into_item' => __('Insert into Art Fair', 'wrklst-plugin'),
                    'uploaded_to_this_item' => __('Uploaded to this Art Fair', 'wrklst-plugin'),
                    'items_list' => __('Art Fairs list', 'wrklst-plugin'),
                    'items_list_navigation' => __('Art Fairs list navigation', 'wrklst-plugin'),
                    'filter_items_list' => __('Filter Art Fairs list', 'wrklst-plugin'),
                ],
            ],
        ];
    }
}
