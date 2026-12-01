<?php

defined( 'ABSPATH' ) || exit;

/**
 * Works out which plugin, theme or core part owns the callbacks attached to a hook.
 */
final class WP_Cron_Doctor_Source_Resolver {
	private static $cache = array();

	/**
	 * @return string[] Human readable owners, empty when the hook has no callbacks.
	 */
	public static function for_hook( $hook ) {
		if ( isset( self::$cache[ $hook ] ) ) {
			return self::$cache[ $hook ];
		}
		global $wp_filter;
		$owners = array();
		if ( isset( $wp_filter[ $hook ] ) && is_object( $wp_filter[ $hook ] ) && ! empty( $wp_filter[ $hook ]->callbacks ) ) {
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$file = self::callback_file( $callback['function'] );
					if ( $file ) {
						$owners[ self::label_for_file( $file ) ] = true;
					}
				}
			}
		}
		self::$cache[ $hook ] = array_slice( array_keys( $owners ), 0, 3 );
		return self::$cache[ $hook ];
	}

	private static function callback_file( $callback ) {
		try {
			if ( is_string( $callback ) && false === strpos( $callback, '::' ) ) {
				$ref = new ReflectionFunction( $callback );
			} elseif ( is_string( $callback ) ) {
				$ref = new ReflectionMethod( $callback );
			} elseif ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( $callback instanceof Closure ) {
				$ref = new ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
			return (string) $ref->getFileName();
		} catch ( Throwable $e ) {
			return '';
		}
	}

	private static function label_for_file( $file ) {
		$file    = wp_normalize_path( $file );
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu      = defined( 'WPMU_PLUGIN_DIR' ) ? wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' : '';
		$themes  = wp_normalize_path( get_theme_root() ) . '/';

		if ( 0 === strpos( $file, $plugins ) ) {
			return self::first_segment( substr( $file, strlen( $plugins ) ) );
		}
		if ( $mu && 0 === strpos( $file, $mu ) ) {
			/* translators: %s is a must-use plugin file or folder name. */
			return sprintf( __( 'mu-plugin: %s', 'wp-cron-doctor' ), self::first_segment( substr( $file, strlen( $mu ) ) ) );
		}
		if ( 0 === strpos( $file, $themes ) ) {
			/* translators: %s is a theme folder name. */
			return sprintf( __( 'theme: %s', 'wp-cron-doctor' ), self::first_segment( substr( $file, strlen( $themes ) ) ) );
		}
		$abspath = wp_normalize_path( ABSPATH );
		if ( 0 === strpos( $file, $abspath . 'wp-includes/' ) || 0 === strpos( $file, $abspath . 'wp-admin/' ) ) {
			return __( 'WordPress core', 'wp-cron-doctor' );
		}
		return wp_basename( $file );
	}

	private static function first_segment( $relative ) {
		$parts = explode( '/', $relative );
		return $parts[0];
	}
}
