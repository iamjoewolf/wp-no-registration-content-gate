<?php
/**
 * Retention: find and purge wnrcg_downloader-only accounts inactive for N months.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Retention
 */
class WNRCG_Retention {

	public const CRON_HOOK = 'wnrcg_retention_purge';

	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Cut-off (UTC mysql datetime): last activity before this is past retention.
	 */
	public static function cutoff(): string {
		$months = max( 1, (int) WNRCG_Settings::get( 'retention_months', 24 ) );
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( '-' . $months . ' months' ) );
	}

	/**
	 * Last activity for retention: wnrcg_last_download, else last form use, else registration date.
	 */
	public static function last_activity( WP_User $user ): string {
		$last = (string) get_user_meta( (int) $user->ID, 'wnrcg_last_download', true );
		if ( $last === '' ) {
			$last = (string) get_user_meta( (int) $user->ID, 'wnrcg_last_seen', true );
		}
		if ( $last === '' ) {
			$last = (string) $user->user_registered;
		}
		return $last;
	}

	/**
	 * Users past retention. Only accounts whose ONLY role is wnrcg_downloader are ever included.
	 *
	 * @return WP_User[]
	 */
	public static function candidates( int $limit = 500 ): array {
		$cutoff = self::cutoff();
		$out    = array();
		$paged  = 1;

		$seen = array();
		foreach ( WNRCG_Role::roles() as $role ) {
			$paged = 1;
			do {
				$users = get_users(
					array(
						'role'    => $role,
						'number'  => 200,
						'paged'   => $paged,
						'orderby' => 'ID',
						'order'   => 'ASC',
					)
				);
				foreach ( $users as $user ) {
					if ( isset( $seen[ $user->ID ] ) || ! WNRCG_Role::is_downloader_only( $user ) ) {
						continue;
					}
					$seen[ $user->ID ] = true;
					if ( strcmp( self::last_activity( $user ), $cutoff ) < 0 ) {
						$out[] = $user;
						if ( count( $out ) >= $limit ) {
							return $out;
						}
					}
				}
				++$paged;
			} while ( count( $users ) === 200 );
		}

		return $out;
	}

	/**
	 * Delete the given user IDs, re-checking every one (role + retention) at delete time.
	 *
	 * @param int[] $ids User IDs.
	 * @return int Number deleted.
	 */
	public static function purge( array $ids ): int {
		$cutoff  = self::cutoff();
		$deleted = 0;
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$user = get_user_by( 'id', $id );
			if ( ! $user || ! WNRCG_Role::is_downloader_only( $user ) ) {
				continue;
			}
			if ( strcmp( self::last_activity( $user ), $cutoff ) >= 0 ) {
				continue;
			}
			if ( WNRCG_Role::delete_downloader( $user ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Daily cron: purges only if "automatic purge" is switched on in settings.
	 */
	public static function run_cron(): void {
		if ( ! WNRCG_Settings::get( 'auto_purge', false ) ) {
			return;
		}
		$ids = array_map( static fn( WP_User $u ) => (int) $u->ID, self::candidates( 500 ) );
		if ( $ids ) {
			self::purge( $ids );
		}
	}
}
