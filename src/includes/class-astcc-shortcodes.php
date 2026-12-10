<?php

namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}


class ASTCC_Shotcodes
{

    private $database_manager;
    public function __construct(?ASTCC_Database_Manager $database_manager = null)
    {
        $this->database_manager =
            $database_manager ?? new ASTCC_Database_Manager();
        $this->add_all_shortcodes();
    }


    public function add_all_shortcodes()
    {

        add_shortcode("quiz_completed_redirect", [$this, "quiz_completed_redirect_shortcode"]);
        add_shortcode("required_quiz", [$this, "required_quiz_shortcode"]);

        add_shortcode("user_display_name", [$this, "shortcode_user_display_name"]);
    }

    function quiz_completed_redirect_shortcode($atts)
    {

        // Define default attributes
        $defaults = array(
            'url' => '#', // Default URL if none provided
        );
        $href = null;
        if (isset($atts[2])) {
            $href = $atts[2];
        }
        // Parse and merge the attributes
        $atts = shortcode_atts($defaults, $atts, 'quiz_completed_redirect');

        // Get the URL from attributes
        $url = $atts['url'];
        if (isset($href)) {

            // Extract URL from the href attribute
            if (preg_match('/href="([^"]+)"/', $href, $matches)) {
                $url = $matches[1];
            }
        }

        $url = esc_url_raw(trim($url));
        if (!wp_validate_redirect($url, false)) {
            $url = home_url();
        }

        // Store the URL in WordPress options with the current user ID
        $user_id = get_current_user_id();
        update_option('quiz_completion_redirect_' . $user_id, $url);

        return ''; // Return empty string as we don't need to output anything
    }

    // A shortcode for the current user's diplay name
    public function shortcode_user_display_name()
    {
        $user = wp_get_current_user();
        $display_name = $user->display_name;
        return esc_html($display_name);
    }

    /**
     * Enforce required-quiz prerequisites before the template can render.
     *
     * The shortcode is only presentation. This early hook owns the access
     * decision, so direct URLs cannot render protected post content without
     * JavaScript.
     *
     * @return void
     */
    public function enforce_required_quiz_access(): void
    {
        if (is_admin() || wp_doing_ajax() || is_feed() || is_embed()) {
            return;
        }
        if (!is_singular()) {
            return;
        }

        $post = get_queried_object();
        if (!$post instanceof \WP_Post) {
            $post = get_post();
        }
        if (!$post instanceof \WP_Post) {
            return;
        }
        if ($post->post_type === 'sfwd-quiz') {
            return;
        }

        $content = (string) $post->post_content;
        if (!has_shortcode($content, 'required_quiz')) {
            return;
        }

        $decision = $this->required_quiz_access_decision(
            $content,
            get_current_user_id(),
            (int) $post->ID
        );
        if ($decision['action'] === 'allow') {
            return;
        }

        if ($decision['action'] === 'redirect' && $decision['url'] !== null) {
            nocache_headers();
            wp_safe_redirect($decision['url'], 302, 'Course Customizer');
            exit;
        }

        status_header(403);
        nocache_headers();
        wp_die(
            'You do not have access to this content.',
            '',
            ['response' => 403]
        );
    }

    /**
     * Decide whether content containing required_quiz shortcodes may render.
     *
     * Kept separate from the redirect/header call so the access decision is
     * testable without ending the request.
     *
     * @return array{action: 'allow'|'redirect'|'deny', url: ?string, quiz_id: ?int}
     */
    public function required_quiz_access_decision(
        string $content,
        ?int $user_id = null,
        int $current_post_id = 0
    ): array {
        $quiz_ids = $this->required_quiz_ids_from_content($content);
        if ($quiz_ids === []) {
            return ['action' => 'allow', 'url' => null, 'quiz_id' => null];
        }

        foreach ($quiz_ids as $quiz_id) {
            if ($quiz_id < 1) {
                return ['action' => 'deny', 'url' => null, 'quiz_id' => null];
            }
            if ($current_post_id > 0 && $quiz_id === $current_post_id) {
                continue;
            }

            $quiz = get_post($quiz_id);
            if (!$quiz || $quiz->post_type !== 'sfwd-quiz') {
                return ['action' => 'deny', 'url' => null, 'quiz_id' => $quiz_id];
            }

            if ($this->database_manager->check_quiz_completion($user_id, $quiz_id)) {
                continue;
            }

            $quiz_url = get_permalink($quiz_id);
            if (!is_string($quiz_url) || $quiz_url === '') {
                return ['action' => 'deny', 'url' => null, 'quiz_id' => $quiz_id];
            }

            return [
                'action' => 'redirect',
                'url' => $quiz_url,
                'quiz_id' => $quiz_id,
            ];
        }

        return ['action' => 'allow', 'url' => null, 'quiz_id' => null];
    }

    /**
     * Extract every quiz_id from required_quiz shortcodes in post content.
     *
     * @return list<int>
     */
    public function required_quiz_ids_from_content(string $content): array
    {
        if (!str_contains($content, 'required_quiz')) {
            return [];
        }

        if (!preg_match_all('/\[required_quiz(?=[\s\]])/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $quiz_ids = [];
        foreach ($matches[0] as $match) {
            $attributes_start = $match[1] + strlen($match[0]);
            $attributes_end = strpos($content, ']', $attributes_start);
            if ($attributes_end === false) {
                continue;
            }

            $attributes = shortcode_parse_atts(
                substr($content, $attributes_start, $attributes_end - $attributes_start)
            );
            $quiz_ids[] = intval(is_array($attributes) ? ($attributes['quiz_id'] ?? 0) : 0);
        }

        return $quiz_ids;
    }

    function required_quiz_shortcode($atts)
    {
        $atts = shortcode_atts(
            array(
                'quiz_id' => 0,
            ),
            $atts,
            'required_quiz'
        );

        $quiz_id = intval($atts['quiz_id']);
        $completed = $this->database_manager->check_quiz_completion(null, $quiz_id);

        if (!$completed) {
            // Get the quiz permalink
            $quiz_url = get_permalink($quiz_id);

            // Check if quiz URL exists
            if (!$quiz_url) {
                return '<div class="quiz-status error">Quiz not found.</div>';
            }

            // The server-side template_redirect gate owns the redirect. This
            // link remains as the no-JavaScript fallback if the shortcode is
            // rendered outside that path.
            $output = '<div class="quiz-status not-completed">';
            $output .= 'Quiz not completed. ';
            $output .= '<a href="' . esc_url($quiz_url) . '">Click here</a> to take the required quiz.';
            $output .= '</div>';

            return $output;
        }

        return;
    }
}
