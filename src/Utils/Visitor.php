<?php

namespace Plover\Form\Utils;

/**
 * Utils for Real IP Addresses, GDPR Anonymization, IP Geolocation, User-Agent, and Basic Resolution
 *
 * @since 1.0.0
 */
class Visitor {

	/**
	 * Get the client's real IP address
	 *
	 * @param bool $anonymize Whether to perform GDPR anonymization
	 *
	 * @return string
	 */
	public static function ip( bool $anonymize = false ): string {
		$ip_keys = [
			'HTTP_CF_CONNECTING_IP',    // Cloudflare connecting visitor IP.
			'HTTP_TRUE_CLIENT_IP',      // Akamai / Cloudflare Enterprise original client IP.
			'HTTP_X_REAL_IP',           // Common Nginx reverse-proxy header.
			'HTTP_CLIENT_IP',           // Legacy proxy header.
			'HTTP_X_FORWARDED_FOR',     // Standard forwarding chain (may contain comma-separated IPs).
			'HTTP_X_FORWARDED',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',              // Direct network peer fallback.
		];

		$ip          = '';
		$found       = false;
		$fallback_ip = '';

		foreach ( $ip_keys as $key ) {
			if ( empty( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
				continue;
			}

			// Unslash before sanitization; sanitize_text_field satisfies the PHPCS
			// validated/sanitized-input sniff, filter_var() does the real IP validation below.
			$server_value = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );

			// Inspect candidate IPs in forwarding order.
			$candidates = explode( ',', $server_value );

			foreach ( $candidates as $candidate ) {
				$candidate = trim( $candidate );

				if ( '' === $candidate ) {
					continue;
				}

				// Prefer the first valid public IP address excluding private and reserved ranges.
				if ( filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) !== false ) {
					$ip    = $candidate;
					$found = true;
					break;
				}

				// Keep the first valid private/reserved IP as a fallback for local or intranet environments.
				if ( '' === $fallback_ip && filter_var( $candidate, FILTER_VALIDATE_IP ) !== false ) {
					$fallback_ip = $candidate;
				}
			}

			if ( $found ) {
				break;
			}
		}

		// Fall back to private/reserved IP or REMOTE_ADDR if no public IP was found.
		if ( '' === $ip ) {
			if ( '' !== $fallback_ip ) {
				$ip = $fallback_ip;
			} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
				$ip = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
			}
		}

		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';

		return $anonymize ? self::anonymize_ip( $ip ) : $ip;
	}

	/**
	 * IP Anonymization
	 * - IPv4: Set the last subnet mask to zero (for example: 192.168.1.123 → 192.168.1.0)
	 * - IPv6: Truncate the last 80 bits (for example: 2001:db8:85a3::8a2e:370:7334 -> 2001:db8:85a3::)
	 *
	 * @param string $ip
	 *
	 * @return string
	 */
	protected static function anonymize_ip( string $ip ): string {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return preg_replace( '/\d+$/', '0', $ip );
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$parts = explode( ':', $ip );
			if ( count( $parts ) > 4 ) {
				$masked = array_slice( $parts, 0, 4 );

				return implode( ':', $masked ) . '::';
			}
		}

		return '0.0.0.0';
	}

	/**
	 * Retrieve the visitor's ISO 3166-1 alpha-2 country code from server/proxy headers.
	 * Does not call any external third-party APIs; returns empty string when undetermined.
	 *
	 * @return string Two-letter uppercase country code or empty string.
	 */
	public static function country_code(): string {
		// Common CDN, edge, and web-server geolocation headers.
		$country_headers = [
			'HTTP_CF_IPCOUNTRY',        // Cloudflare country header.
			'HTTP_X_COUNTRY_CODE',      // Generic custom/gateway country header.
			'HTTP_GEOIP_COUNTRY_CODE',  // Nginx GeoIP header.
			'GEOIP_COUNTRY_CODE',       // Apache / FastCGI GeoIP environment variable.
			'HTTP_X_VERCEL_IP_COUNTRY', // Vercel edge country header.
			'HTTP_FASTLY_COUNTRY_CODE', // Fastly country header.
		];

		foreach ( $country_headers as $header ) {
			if ( empty( $_SERVER[ $header ] ) || ! is_string( $_SERVER[ $header ] ) ) {
				continue;
			}

			$code = strtoupper( trim( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) ) );

			// Accept only standard two-letter codes and ignore placeholder values.
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && 'XX' !== $code && 'T1' !== $code ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Retrieve and sanitize the client User-Agent header.
	 * Strips control characters and enforces a maximum length to prevent log injection or bloat.
	 *
	 * @param int $max_length Maximum allowed character length.
	 *
	 * @return string Sanitized User-Agent string or 'Unknown' if missing.
	 */
	public static function user_agent( int $max_length = 512 ): string {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) || ! is_string( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return 'Unknown';
		}

		$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );

		// Remove ASCII control characters (e.g., CR, LF, NUL) to prevent log injection.
		$ua = preg_replace( '/[\x00-\x1F\x7F]/', '', $ua );
		if ( ! is_string( $ua ) ) {
			return 'Unknown';
		}

		$ua = trim( $ua );
		if ( '' === $ua ) {
			return 'Unknown';
		}

		$limit = max( 64, $max_length );
		if ( function_exists( 'mb_substr' ) ) {
			$ua = mb_substr( $ua, 0, $limit, 'UTF-8' );
		} else {
			$ua = substr( $ua, 0, $limit );
		}

		return $ua;
	}

	/**
	 * Parse a User-Agent string and return browser and OS information.
	 *
	 * PHP port of the JavaScript `parseUserAgent` helper. The detection order and
	 * the matching rules are kept identical to the original implementation.
	 *
	 * @param string|null $ua User agent string, usually $_SERVER['HTTP_USER_AGENT'].
	 * @param bool $toString When true, return a short "<browser> <version> / <os>" string.
	 *
	 * @return array|string          Array with 'browser' and 'os' keys, or a string when $toString is true.
	 */
	public static function parse_user_agent( $ua, $toString = false ) {
		$result = [
			'browser' => [ 'name' => 'unknown', 'version' => 'unknown' ],
			'os'      => [ 'name' => 'unknown', 'version' => 'unknown' ],
		];

		// Same behaviour as the JS version: an invalid UA always returns the array,
		// even when $toString is true.
		if ( ! is_string( $ua ) || $ua === '' ) {
			return $result;
		}

		// ---------- Detect OS ----------
		$osPatterns = [
			// Windows
			[ 'name' => 'Windows 11', 'regex' => '~Windows NT 10\.0; Win64; x64~' ],
			[ 'name' => 'Windows 10', 'regex' => '~Windows NT 10\.0~' ],
			[ 'name' => 'Windows 8.1', 'regex' => '~Windows NT 6\.3~' ],
			[ 'name' => 'Windows 8', 'regex' => '~Windows NT 6\.2~' ],
			[ 'name' => 'Windows 7', 'regex' => '~Windows NT 6\.1~' ],
			[ 'name' => 'Windows Vista', 'regex' => '~Windows NT 6\.0~' ],
			[ 'name' => 'Windows XP', 'regex' => '~Windows NT 5\.[12]~' ],
			[ 'name' => 'Windows 2000', 'regex' => '~Windows NT 5\.0~' ],
			// macOS
			[ 'name' => 'macOS', 'regex' => '~Mac OS X ([_\d]+)~', 'version' => true ],
			// iOS (iPhone / iPad / iPod)
			[ 'name' => 'iOS', 'regex' => '~OS (\d+[_\d]+) like Mac OS X~', 'version' => true ],
			// Android
			[ 'name' => 'Android', 'regex' => '~Android (\d+[.\d]*)~', 'version' => true ],
			// Linux
			[ 'name' => 'Linux', 'regex' => '~Linux~' ],
			// Chrome OS
			[ 'name' => 'Chrome OS', 'regex' => '~CrOS~' ],
		];

		foreach ( $osPatterns as $pattern ) {
			if ( ! preg_match( $pattern['regex'], $ua, $match ) ) {
				continue;
			}

			$result['os']['name'] = $pattern['name'];

			if ( ! empty( $pattern['version'] ) && isset( $match[1] ) && $match[1] !== '' ) {
				// Convert underscore-separated versions to dot notation,
				// e.g. "10_15_7" -> "10.15.7".
				$result['os']['version'] = str_replace( '_', '.', $match[1] );
			} elseif ( strpos( $pattern['name'], 'Windows' ) === 0 ) {
				// Windows patterns embed the version in the name itself.
				$parts                   = explode( ' ', $pattern['name'] );
				$result['os']['version'] = $parts[1] ?? 'unknown';
			}

			break;
		}

		// ---------- Detect Browser ----------
		// Checked in order of priority, because many browsers masquerade as others.
		$browserPatterns = [
			// Edge (the Chromium-based Edge UA includes "Edg/")
			[ 'name' => 'Edge', 'regex' => '~Edg/([\d.]+)~' ],
			// Opera / OPR
			[ 'name' => 'Opera', 'regex' => '~OPR/([\d.]+)~' ],
			// Chrome must come before Safari, since Chrome's UA also contains "Safari".
			// Exclude cases containing "Edg" or "OPR".
			[ 'name' => 'Chrome', 'regex' => '~Chrome/([\d.]+)~', 'not' => '~Edg|OPR~' ],
			// Safari (only when the UA is not Chrome/Chrome iOS/Firefox iOS)
			[ 'name' => 'Safari', 'regex' => '~Version/([\d.]+).*Safari~', 'not' => '~Chrome|CriOS|FxiOS~' ],
			// Firefox
			[ 'name' => 'Firefox', 'regex' => '~Firefox/([\d.]+)~' ],
			// Internet Explorer
			[ 'name' => 'IE', 'regex' => '~MSIE ([\d.]+)~' ],
			[ 'name' => 'IE', 'regex' => '~Trident/.*rv:([\d.]+)~' ], // IE 11
			// Chrome Mobile (CriOS)
			[ 'name' => 'Chrome', 'regex' => '~CriOS/([\d.]+)~' ],
			// Firefox Mobile (FxiOS)
			[ 'name' => 'Firefox', 'regex' => '~FxiOS/([\d.]+)~' ],
		];

		foreach ( $browserPatterns as $pattern ) {
			// Skip the pattern when its exclusion regex matches the UA.
			if ( isset( $pattern['not'] ) && preg_match( $pattern['not'], $ua ) ) {
				continue;
			}

			if ( ! preg_match( $pattern['regex'], $ua, $match ) ) {
				continue;
			}

			$result['browser']['name'] = $pattern['name'];

			// Keep only the major version (the first numeric segment).
			$major                        = explode( '.', $match[1] )[0];
			$result['browser']['version'] = $major !== '' ? $major : $match[1];

			break;
		}

		// Fallback: no browser matched, but the UA contains "Safari"
		// (very old Safari builds without a "Version/" token).
		if ( $result['browser']['name'] === 'unknown' && preg_match( '~Safari~i', $ua ) ) {
			$result['browser']['name'] = 'Safari';

			if ( preg_match( '~Version/([\d.]+)~', $ua, $match ) ) {
				$result['browser']['version'] = explode( '.', $match[1] )[0];
			}
		}

		return $toString
			? $result['browser']['name'] . ' ' . $result['browser']['version'] . ' / ' . $result['os']['name']
			: $result;
	}
}