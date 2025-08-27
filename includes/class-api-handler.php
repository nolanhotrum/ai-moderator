<?php
if ( ! class_exists('AI_Moderator_API') ) {

    class AI_Moderator_API {
        const API_URL = 'https://commentanalyzer.googleapis.com/v1alpha1/comments:analyze';

        /**
         * Analyze text and return toxicity information or WP_Error on failure.
         *
         * @param string $text
         * @param string $api_key
         * @return array|WP_Error
         */
        public static function analyze_text($text, $api_key) {
            if (empty($api_key) || empty($text)) {
                return new WP_Error('missing_input', 'Missing API key or text.');
            }

            // Build payload
            $payload = [
                'comment' => ['text' => $text],
                'languages' => ['en'],
                'requestedAttributes' => [
                    'TOXICITY' => new stdClass(),
                    'SEVERE_TOXICITY' => new stdClass()
                ]
            ];

            // Build URL safely (avoid relying on add_query_arg here)
            $url = self::API_URL . '?key=' . rawurlencode($api_key);

            $args = [
                'body'    => wp_json_encode($payload),
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ],
                'timeout' => 15,
            ];

            // Perform request
            $response = wp_remote_post($url, $args);

            if (is_wp_error($response)) {
                // pass WP_Error upward with details
                return new WP_Error('http_request_failed', $response->get_error_message(), $response->get_error_data());
            }

            $status = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);

            // decode JSON safely
            $decoded = json_decode($body, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return new WP_Error('json_decode_error', 'Invalid JSON returned from API', ['body' => $body]);
            }

            if ($status !== 200) {
                $message = isset($decoded['error']['message']) ? $decoded['error']['message'] : 'Non-200 response from API';
                return new WP_Error('api_error', $message, ['status' => $status, 'body' => $body]);
            }

            // pull scores defensively
            $toxicity = $decoded['attributeScores']['TOXICITY']['summaryScore']['value'] ?? 0;
            $severe_toxicity = $decoded['attributeScores']['SEVERE_TOXICITY']['summaryScore']['value'] ?? 0;
            $final_score = max((float)$toxicity, (float)$severe_toxicity);

            return [
                'toxicity_score' => $final_score,
                'raw' => $decoded
            ];
        }
    }

}