<?php
defined('ABSPATH') || exit;

/** Enable the existing game editor without changing Elementor's saved settings. */
function ipt_game_elementor_support() {
    if (post_type_exists('gioco')) {
        add_post_type_support('gioco', 'elementor');
    }
}
add_action('init', 'ipt_game_elementor_support', 20);

/** Canvas/Full Width must not replace the template that checks game access. */
function ipt_game_editorial_template($template) {
    return is_singular('gioco') ? dirname(__DIR__) . '/single-gioco.php' : $template;
}
add_filter('template_include', 'ipt_game_editorial_template', PHP_INT_MAX);

/** The catalog REST response must not publish the newly added editorial body. */
function ipt_game_editorial_rest_response($response, $post) {
    if (!current_user_can('edit_post', $post->ID)) {
        $data = $response->get_data();
        unset($data['content'], $data['excerpt']);
        $response->set_data($data);
    }
    return $response;
}
add_filter('rest_prepare_gioco', 'ipt_game_editorial_rest_response', 20, 2);

function ipt_game_editorial_excerpt($excerpt, $post) {
    if ($post && get_post_type($post->ID) === 'gioco' && !current_user_can('edit_post', $post->ID)) {
        return '';
    }
    return $excerpt;
}
add_filter('get_the_excerpt', 'ipt_game_editorial_excerpt', 20, 2);

function ipt_game_editorial_feed($content) {
    return get_post_type(get_the_ID()) === 'gioco' ? '' : $content;
}
add_filter('the_content_feed', 'ipt_game_editorial_feed', 20);

/** An editor preview is allowed only for the current game's authorized editor. */
function ipt_game_is_editorial_preview($game_id) {
    if (!is_user_logged_in() || !current_user_can('edit_post', $game_id)
        || !class_exists('\Elementor\Plugin')) {
        return false;
    }
    $elementor = \Elementor\Plugin::$instance;
    return $elementor && isset($elementor->preview)
        && $elementor->preview->is_preview_mode((int) $game_id);
}

/** Image/video-only Elementor layouts also count as editorial content. */
function ipt_game_has_editorial_content($game_id) {
    if (class_exists('\Elementor\Plugin')) {
        $elementor = \Elementor\Plugin::$instance;
        $document = $elementor && isset($elementor->documents) ? $elementor->documents->get($game_id) : null;
        if ($document && $document->is_built_with_elementor()) {
            return !empty($document->get_elements_data());
        }
    }
    return trim((string) get_post_field('post_content', $game_id)) !== '';
}

/** Call only inside the main Loop, after game access or editor permissions pass. */
function ipt_game_render_editorial($game_id, $description, $editing = false) {
    if ($editing || ipt_game_has_editorial_content($game_id)) {
        echo '<div class="game-editorial">';
        // Standard WordPress rendering lets Elementor add its content, assets and editor wrapper.
        the_content();
        echo '</div>';
    } elseif ($description) {
        echo '<p class="game-description">' . esc_html($description) . '</p>';
    }
}
