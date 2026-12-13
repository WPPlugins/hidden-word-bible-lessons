<?php
/**
 * Block throwaway / disposable email domains on public signup.
 *
 * @package Hidden_Word_Bible_Lessons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HWBL_Disposable_Email
 */
class HWBL_Disposable_Email {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'registration_errors', array( __CLASS__, 'filter_registration_errors' ), 10, 3 );
		add_action( 'user_profile_update_errors', array( __CLASS__, 'profile_update_errors' ), 10, 3 );
	}

	/**
	 * Whether an address uses a disposable mailbox domain.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function is_disposable( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! is_email( $email ) ) {
			return false;
		}

		$domain = substr( (string) strrchr( $email, '@' ), 1 );
		$domain = trim( $domain, '.' );
		if ( '' === $domain ) {
			return false;
		}

		$allow = self::allowed_domains();
		if ( isset( $allow[ $domain ] ) ) {
			return false;
		}

		$blocked = self::blocked_domains();
		if ( isset( $blocked[ $domain ] ) ) {
			return true;
		}

		foreach ( self::blocked_suffixes() as $suffix ) {
			if ( $domain === $suffix || substr( $domain, - ( strlen( $suffix ) + 1 ) ) === '.' . $suffix ) {
				return true;
			}
		}

		foreach ( explode( '.', $domain ) as $label ) {
			if ( isset( self::blocked_labels()[ $label ] ) ) {
				return true;
			}
		}

		return (bool) apply_filters( 'hwbl_email_is_disposable', false, $email, $domain );
	}

	/**
	 * WP_Error when the address should be rejected, otherwise null.
	 *
	 * @param string $email Email.
	 * @return WP_Error|null
	 */
	public static function reject_if_disposable( $email ) {
		if ( ! self::is_disposable( $email ) ) {
			return null;
		}

		return new WP_Error(
			'hwbl_disposable_email',
			__( 'Please use a regular email address. Temporary or disposable addresses are not allowed.', 'hidden-word-bible-lessons' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * WordPress native registration.
	 *
	 * @param WP_Error $errors               Errors.
	 * @param string   $sanitized_user_login Login.
	 * @param string   $user_email           Email.
	 * @return WP_Error
	 */
	public static function filter_registration_errors( $errors, $sanitized_user_login, $user_email ) {
		unset( $sanitized_user_login );
		if ( ! $errors instanceof WP_Error ) {
			$errors = new WP_Error();
		}
		$blocked = self::reject_if_disposable( $user_email );
		if ( $blocked ) {
			$errors->add( $blocked->get_error_code(), $blocked->get_error_message() );
		}
		return $errors;
	}

	/**
	 * Block members from changing their profile email to a throwaway domain.
	 * Administrators can still set any address.
	 *
	 * @param WP_Error $errors Errors.
	 * @param bool     $update Whether this is an update.
	 * @param WP_User  $user   User being saved.
	 */
	public static function profile_update_errors( $errors, $update, $user ) {
		unset( $update );
		if ( current_user_can( 'create_users' ) ) {
			return;
		}
		$email = ( is_object( $user ) && isset( $user->user_email ) ) ? (string) $user->user_email : '';
		$blocked = self::reject_if_disposable( $email );
		if ( $blocked && $errors instanceof WP_Error ) {
			$errors->add( $blocked->get_error_code(), $blocked->get_error_message() );
		}
	}

	/**
	 * Domains that look unusual but belong to real sign-in products.
	 *
	 * @return array<string, true>
	 */
	private static function allowed_domains() {
		$domains = array(
			'privaterelay.appleid.com'  => true,
			'users.noreply.google.com'  => true,
		);
		return (array) apply_filters( 'hwbl_disposable_email_allow_domains', $domains );
	}

	/**
	 * Exact disposable domains.
	 *
	 * @return array<string, true>
	 */
	private static function blocked_domains() {
		$list = array(
			'10minutemail.com',
			'10minutemail.net',
			'burnermail.io',
			'discard.email',
			'dispostable.com',
			'emailondeck.com',
			'fakeinbox.com',
			'getnada.com',
			'guerillamail.com',
			'guerrillamail.com',
			'guerrillamail.net',
			'guerrillamail.org',
			'harakirimail.com',
			'inboxkitten.com',
			'mailinator.com',
			'mailnesia.com',
			'mailtemp.net',
			'maildrop.cc',
			'minuteinbox.com',
			'mohmal.com',
			'mytemp.email',
			'sharklasers.com',
			'temp-mail.org',
			'tempail.com',
			'tempinbox.com',
			'tempmail.com',
			'tempmailo.com',
			'throwaway.email',
			'trashmail.com',
			'trashmail.de',
			'yopmail.com',
		);
		$map = array();
		foreach ( $list as $domain ) {
			$map[ $domain ] = true;
		}
		return (array) apply_filters( 'hwbl_disposable_email_domains', $map );
	}

	/**
	 * Parent domains whose subdomains are also throwaway (pipaya.fckmail.online).
	 *
	 * @return string[]
	 */
	private static function blocked_suffixes() {
		$suffixes = array(
			'fckmail.online',
			'searchmail.club',
		);
		return (array) apply_filters( 'hwbl_disposable_email_suffixes', $suffixes );
	}

	/**
	 * Host labels that identify a temp-mail service in any subdomain.
	 *
	 * @return array<string, true>
	 */
	private static function blocked_labels() {
		$labels = array(
			'10minutemail'   => true,
			'disposablemail' => true,
			'fakeinbox'      => true,
			'fckmail'        => true,
			'guerrillamail'  => true,
			'mailinator'     => true,
			'maildrop'       => true,
			'searchmail'     => true,
			'temp-mail'      => true,
			'tempmail'       => true,
			'throwaway'      => true,
			'tmpmail'        => true,
			'trash-mail'     => true,
			'trashmail'      => true,
			'yopmail'        => true,
		);
		return (array) apply_filters( 'hwbl_disposable_email_labels', $labels );
	}
}
