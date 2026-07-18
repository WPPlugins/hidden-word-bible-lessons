<?php
/**
 * AI research and explanation for the Bible reader.
 *
 * @package The_Hidden_Word_Premium
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Legacy thw_/THW_ identifiers retained for shortcode/option backward compatibility.


/**
 * Class THW_Premium_Bible_Reader_Explain
 */
class THW_Premium_Bible_Reader_Explain {

	const RATE_LIMIT  = 10;
	const RATE_WINDOW = 3600;

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'hwbl_bible_reader_features', array( __CLASS__, 'filter_reader_features' ) );
	}

	/**
	 * Whether AI explain is available in the Bible reader.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return thw_premium_ai_frontend_available();
	}

	/**
	 * Add explain flag to reader features.
	 *
	 * @param array<string, bool> $features Feature flags.
	 * @return array<string, bool>
	 */
	public static function filter_reader_features( $features ) {
		$features['explain'] = self::is_available();
		return $features;
	}

	/**
	 * Register REST routes.
	 */
	public static function register_routes() {
		$route = array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'rest_explain' ),
			'permission_callback' => static function () {
				return current_user_can( 'read' );
			},
			'args'                => array(
				'book_id'     => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'chapter'     => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'verse'       => array(
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
					'default'           => 0,
				),
				'translation' => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
					'default'           => '',
				),
				'scope'       => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
					'default'           => 'verse',
				),
				'tradition'   => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_key',
					'default'           => '',
				),
			),
		);

		register_rest_route( 'hwbl/v1', '/bible-explain', $route );
		register_rest_route( 'thw/v1', '/bible-explain', $route );
	}

	/**
	 * REST: explain the current verse or chapter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_explain( $request ) {
		if ( ! self::is_available() ) {
			return new WP_Error(
				'thw_ai_disabled',
				__( 'AI explanation is not enabled on this site.', 'hidden-word-bible-lessons' ),
				array( 'status' => 403 )
			);
		}

		if ( ! class_exists( 'HWBL_Bible_Reader' ) || ! HWBL_Bible_Reader::is_enabled() ) {
			return new WP_Error(
				'hwbl_reader_disabled',
				__( 'The Bible reader is not available.', 'hidden-word-bible-lessons' ),
				array( 'status' => 403 )
			);
		}

		$book_id     = max( 1, (int) $request['book_id'] );
		$chapter     = max( 1, (int) $request['chapter'] );
		$verse       = max( 0, (int) $request['verse'] );
		$scope       = self::normalize_scope( (string) $request['scope'], $verse );
		$translation = HWBL_Bible_Reader::resolve_translation_for_request( (string) $request['translation'] );
		if ( ! $translation ) {
			return new WP_Error(
				'invalid_translation',
				__( 'That translation is not available.', 'hidden-word-bible-lessons' ),
				array( 'status' => 400 )
			);
		}

		if ( 'verse' === $scope && $verse < 1 ) {
			return new WP_Error(
				'verse_required',
				__( 'Select a verse or choose “Explain chapter”.', 'hidden-word-bible-lessons' ),
				array( 'status' => 400 )
			);
		}

		if ( ! self::check_rate_limit( get_current_user_id() ) ) {
			return new WP_Error(
				'thw_ai_rate_limit',
				__( 'Hourly AI explanation limit reached.', 'hidden-word-bible-lessons' ),
				array( 'status' => 429 )
			);
		}

		$payload = self::build_payload( $book_id, $chapter, $verse, $translation, $scope );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$context   = self::build_topic_context( $payload, $scope );
		$tradition = sanitize_key( (string) $request['tradition'] );
		$resolved  = thw_premium_resolve_explain_rules_for_request( $tradition, $context );
		$rules     = $resolved['rules'];
		$checklist = ! empty( $resolved['checklist'] ) ? $resolved['checklist'] : $rules;
		$preset    = $resolved['preset'];

		if ( is_user_logged_in() && thw_premium_user_tradition_enabled() && 'site' !== $preset ) {
			thw_premium_set_user_tradition_preset( get_current_user_id(), $preset );
		}

		$cache_key = self::build_cache_key( $payload, $scope, $rules, $resolved['digest_hash'], $preset );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return new WP_REST_Response(
				array(
					'content'           => $cached,
					'scope'             => $scope,
					'reference'         => $payload['reference'],
					'cached'            => true,
					'tradition'         => $preset,
					'complianceFlagged' => false,
					'lessonUrl'         => $payload['lesson_url'] ?? '',
				)
			);
		}

		$prompt             = self::build_prompt( $payload, $scope );
		$system_instruction = thw_premium_build_ai_system_instruction( $rules );
		$result             = THW_Premium_AI_Client::generate_text( $prompt, $system_instruction );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$flagged = false;
		if ( thw_premium_ai_compliance_check_enabled() ) {
			$check = THW_Premium_AI_Client::check_compliance( $checklist, wp_strip_all_tags( $result ) );
			if ( ! $check['compliant'] ) {
				$flagged      = true;
				$retry_system = $system_instruction
					. "\n\nYour previous answer was flagged for this specific issue: {$check['reason']} Revise your answer so it fully complies with the Rules above.";
				$retry        = THW_Premium_AI_Client::generate_text( $prompt, $retry_system );
				if ( ! is_wp_error( $retry ) ) {
					$result  = $retry;
					$check2  = THW_Premium_AI_Client::check_compliance( $checklist, wp_strip_all_tags( $result ) );
					$flagged = ! $check2['compliant'];
				}
				if ( $flagged && 'block' === thw_premium_get_ai_compliance_failure_action() ) {
					return new WP_Error(
						'thw_ai_compliance_failed',
						__( 'We could not generate an explanation that follows the selected tradition’s guidelines. Please try again.', 'hidden-word-bible-lessons' ),
						array( 'status' => 502 )
					);
				}
			}
		}

		$html = THW_Premium_AI_Client::format_html_response( $result );
		set_transient( $cache_key, $html, DAY_IN_SECONDS );
		self::increment_rate_limit( get_current_user_id() );

		return new WP_REST_Response(
			array(
				'content'           => $html,
				'scope'             => $scope,
				'reference'         => $payload['reference'],
				'cached'            => false,
				'tradition'         => $preset,
				'complianceFlagged' => $flagged,
				'lessonUrl'         => $payload['lesson_url'] ?? '',
			)
		);
	}

	/**
	 * Normalize explain scope.
	 *
	 * @param string $scope Scope slug.
	 * @param int    $verse Verse number.
	 * @return string
	 */
	public static function normalize_scope( $scope, $verse ) {
		$scope = sanitize_key( $scope );
		if ( 'chapter' === $scope ) {
			return 'chapter';
		}
		if ( $verse < 1 ) {
			return 'chapter';
		}
		return 'verse';
	}

	/**
	 * Build explain payload from reader chapter data.
	 *
	 * @param int    $book_id     Book ID.
	 * @param int    $chapter     Chapter.
	 * @param int    $verse       Verse number.
	 * @param string $translation Translation slug.
	 * @param string $scope       Scope slug.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function build_payload( $book_id, $chapter, $verse, $translation, $scope ) {
		$chapter_payload = HWBL_Bible_Reader::get_chapter( $book_id, $chapter, $translation );
		if ( ! is_array( $chapter_payload ) || empty( $chapter_payload['verses'] ) ) {
			return new WP_Error(
				'chapter_unavailable',
				__( 'Could not load this passage for explanation.', 'hidden-word-bible-lessons' ),
				array( 'status' => 404 )
			);
		}

		$reference = HWBL_Books::format_reference( $book_id, $chapter, $verse > 0 ? $verse : 1, $verse > 0 ? $verse : 0 );
		if ( 'chapter' === $scope ) {
			$reference = HWBL_Books::get_name( $book_id ) . ' ' . $chapter;
		}

		$payload = array(
			'book_id'     => $book_id,
			'chapter'     => $chapter,
			'verse'       => $verse,
			'translation' => $translation,
			'reference'   => $reference,
			'scope'       => $scope,
			'verses'      => $chapter_payload['verses'],
			'headings'    => isset( $chapter_payload['headings'] ) ? $chapter_payload['headings'] : array(),
		);

		if ( 'verse' === $scope && $verse > 0 ) {
			$payload['text'] = self::extract_verse_text( $chapter_payload['verses'], $verse );
			if ( '' === $payload['text'] ) {
				return new WP_Error(
					'verse_unavailable',
					__( 'That verse could not be loaded.', 'hidden-word-bible-lessons' ),
					array( 'status' => 404 )
				);
			}
			$payload['follow_on'] = self::extract_follow_on_text( $chapter_payload['verses'], $verse, 3 );
		} else {
			$payload['text'] = self::format_chapter_text( $chapter_payload['verses'] );
		}

		self::attach_curriculum_context( $payload, $book_id, $chapter, $verse, $scope );

		return $payload;
	}

	/**
	 * Pull verse text from chapter rows.
	 *
	 * @param array<int, array<string, mixed>> $verses Verse rows.
	 * @param int                              $verse  Verse number.
	 * @return string
	 */
	private static function extract_verse_text( $verses, $verse ) {
		foreach ( $verses as $row ) {
			if ( (int) ( $row['number'] ?? 0 ) === (int) $verse ) {
				return trim( (string) ( $row['text'] ?? '' ) );
			}
		}
		return '';
	}

	/**
	 * Build follow-on verse text for a single-verse explain.
	 *
	 * @param array<int, array<string, mixed>> $verses Verse rows.
	 * @param int                              $verse  Starting verse.
	 * @param int                              $count  How many following verses.
	 * @return string
	 */
	private static function extract_follow_on_text( $verses, $verse, $count ) {
		$lines = array();
		foreach ( $verses as $row ) {
			$num = (int) ( $row['number'] ?? 0 );
			if ( $num <= $verse || $num > $verse + $count ) {
				continue;
			}
			$text = trim( (string) ( $row['text'] ?? '' ) );
			if ( '' !== $text ) {
				$lines[] = $num . ' ' . $text;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Format chapter verses for the prompt.
	 *
	 * @param array<int, array<string, mixed>> $verses Verse rows.
	 * @return string
	 */
	private static function format_chapter_text( $verses ) {
		$lines = array();
		foreach ( $verses as $row ) {
			$num  = (int) ( $row['number'] ?? 0 );
			$text = trim( (string) ( $row['text'] ?? '' ) );
			if ( $num > 0 && '' !== $text ) {
				$lines[] = $num . ' ' . $text;
			}
		}
		$text = implode( "\n", $lines );
		if ( strlen( $text ) > 12000 ) {
			$text = substr( $text, 0, 12000 ) . "\n…";
		}
		return $text;
	}

	/**
	 * Attach curriculum lesson context when available.
	 *
	 * @param array<string, mixed> $payload Payload (by reference).
	 * @param int                  $book_id Book ID.
	 * @param int                  $chapter Chapter.
	 * @param int                  $verse   Verse.
	 * @param string               $scope   Scope.
	 * @return void
	 */
	private static function attach_curriculum_context( &$payload, $book_id, $chapter, $verse, $scope ) {
		if ( ! class_exists( 'HWBL_Verse_Memorize' ) || ! class_exists( 'HWBL_CPT_Lesson' ) ) {
			return;
		}

		$lookup_verse = 'verse' === $scope && $verse > 0 ? $verse : 0;
		if ( $lookup_verse < 1 ) {
			return;
		}

		$lesson_id = HWBL_Verse_Memorize::find_lesson_by_reference( $book_id, $chapter, $lookup_verse, $lookup_verse );
		if ( ! $lesson_id ) {
			return;
		}

		$lesson = HWBL_CPT_Lesson::get_lesson_data( $lesson_id );
		if ( empty( $lesson['lesson_number'] ) ) {
			return;
		}

		$payload['lesson_url']      = get_permalink( $lesson_id );
		$payload['lesson_context']  = wp_strip_all_tags( (string) ( $lesson['historical_context'] ?? '' ) );
		$payload['lesson_narrative'] = wp_strip_all_tags( (string) ( $lesson['preceding_narrative'] ?? '' ) );
	}

	/**
	 * Build topic context for doctrine routing.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @param string               $scope   Scope.
	 * @return string
	 */
	private static function build_topic_context( $payload, $scope ) {
		$parts = array(
			isset( $payload['reference'] ) ? (string) $payload['reference'] : '',
			isset( $payload['text'] ) ? (string) $payload['text'] : '',
			isset( $payload['lesson_context'] ) ? (string) $payload['lesson_context'] : '',
			isset( $payload['lesson_narrative'] ) ? (string) $payload['lesson_narrative'] : '',
			$scope,
		);
		return implode( "\n", array_filter( array_map( 'trim', $parts ) ) );
	}

	/**
	 * Build the AI user prompt.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @param string               $scope   Scope.
	 * @return string
	 */
	public static function build_prompt( $payload, $scope ) {
		$reference = isset( $payload['reference'] ) ? (string) $payload['reference'] : '';
		$text      = isset( $payload['text'] ) ? (string) $payload['text'] : '';

		if ( 'chapter' === $scope ) {
			$prompt  = "You are helping someone study a full Bible chapter during personal reading.\n";
			$prompt .= "Write a clear, pastoral overview in HTML using <h3> section headings and <p> paragraphs only.\n";
			$prompt .= "Do not invent exact Bible quotations beyond the chapter text supplied below.\n\n";
			$prompt .= "Cover these sections in order:\n";
			$prompt .= "1) <h3>Setting and flow</h3> — What is happening in this chapter and how does it fit the book?\n";
			$prompt .= "2) <h3>Key themes</h3> — Main ideas, repeated words, and turning points.\n";
			$prompt .= "3) <h3>Important verses</h3> — Highlight 2–4 pivotal verses from the supplied text and explain why they matter.\n";
			$prompt .= "4) <h3>Living it today</h3> — Practical application for faith and daily life.\n\n";
			$prompt .= 'Reference: ' . $reference . "\n\n";
			$prompt .= "Chapter text:\n" . $text . "\n";
		} else {
			$prompt  = "You are explaining a Bible verse someone is reading in a chapter view.\n";
			$prompt .= "Write a clear, pastoral explanation in HTML using <h3> section headings and <p> paragraphs only.\n";
			$prompt .= "Do not invent exact Bible quotations beyond the verse text supplied below.\n\n";
			$prompt .= "Cover these sections in order:\n";
			$prompt .= "1) <h3>Historical lead-up</h3> — What leads into this verse in the biblical narrative?\n";
			$prompt .= "2) <h3>Why it was written</h3> — Occasion, audience, or purpose behind these words.\n";
			$prompt .= "3) <h3>True meaning</h3> — Meaning in context: key words, speaker, and what the text is saying.\n";
			$prompt .= "4) <h3>Living it today</h3> — Practical ways this verse can shape daily life.\n";
			$prompt .= "5) <h3>What follows</h3> — If follow-on verses are provided, explain how the thought continues.\n\n";
			$prompt .= 'Reference: ' . $reference . "\n\n";
			$prompt .= "Verse text:\n" . $text . "\n";

			if ( ! empty( $payload['follow_on'] ) ) {
				$prompt .= "\nFollow-on verses (for section 5):\n" . (string) $payload['follow_on'] . "\n";
			}
		}

		if ( ! empty( $payload['lesson_context'] ) ) {
			$prompt .= "\nCurriculum historical context (use as background; do not quote verbatim unless helpful):\n" . (string) $payload['lesson_context'] . "\n";
		}
		if ( ! empty( $payload['lesson_narrative'] ) ) {
			$prompt .= "\nCurriculum narrative lead-up:\n" . (string) $payload['lesson_narrative'] . "\n";
		}

		return $prompt;
	}

	/**
	 * Build transient cache key.
	 *
	 * @param array<string, mixed> $payload     Payload.
	 * @param string               $scope       Scope.
	 * @param string               $rules       Rules text.
	 * @param string               $digest_hash Digest hash.
	 * @param string               $preset      Tradition preset.
	 * @return string
	 */
	private static function build_cache_key( $payload, $scope, $rules, $digest_hash, $preset ) {
		return 'thw_bible_explain_' . md5(
			wp_json_encode(
				array(
					'reference'   => $payload['reference'] ?? '',
					'translation' => $payload['translation'] ?? '',
					'scope'       => $scope,
					'text'        => $payload['text'] ?? '',
					'rules'       => $rules,
					'digest'      => $digest_hash,
					'preset'      => $preset,
				)
			)
		);
	}

	/**
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function check_rate_limit( $user_id ) {
		$key   = 'thw_ai_explain_' . (int) $user_id;
		$count = (int) get_transient( $key );
		return $count < self::RATE_LIMIT;
	}

	/**
	 * @param int $user_id User ID.
	 * @return void
	 */
	private static function increment_rate_limit( $user_id ) {
		$key   = 'thw_ai_explain_' . (int) $user_id;
		$count = (int) get_transient( $key );
		set_transient( $key, $count + 1, self::RATE_WINDOW );
	}
}
