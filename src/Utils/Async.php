<?php

namespace Plover\Form\Utils;

/**
 * Execute Asynchronous Tasks
 *
 * @since 1.0.0
 */
class Async {
	/**
	 * Check if the queue is available
	 *
	 * @param $threshold_seconds
	 *
	 * @return bool
	 */
	public static function available( $threshold_seconds = 3 * HOUR_IN_SECONDS ) {
		$result = get_option( 'plover_form_as_test_result', array() );
		if ( ! is_array( $result ) || empty( $result['timestamp'] ) ) {
			return false;
		}

		if ( $result['status'] !== 'completed' ) {
			return false;
		}

		$last_executed = (int) $result['timestamp'];

		$now = time();

		// If it has never been executed, or if the time since the last successful execution has exceeded the threshold,
		// this indicates a queue failure.
		if ( 0 === $last_executed || ( $now - $last_executed ) > $threshold_seconds ) {
			return false;
		}

		return true;
	}

	/**
	 * Enqueue an action to run one time, as soon as possible
	 *
	 * @param string $hook The hook to trigger.
	 * @param array $args Arguments to pass when the hook triggers.
	 * @param string $group The group to assign this job to.
	 * @param bool $unique Whether the action should be unique. It will not be scheduled if another pending or running action has the same hook and group parameters.
	 * @param int $priority Lower values take precedence over higher values. Defaults to 10, with acceptable values falling in the range 0-255.
	 *
	 * @return int The action ID. Zero if there was an error scheduling the action and -1 run sync.
	 */
	public static function dispatch( $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
		if ( self::available() ) {
			return as_enqueue_async_action( $hook, $args, $group, $unique, $priority );
		}

		self::sync( $hook, $args );

		return - 1;
	}

	/**
	 * Schedule an action to run one time
	 *
	 * @param int $timestamp When the job will run.
	 * @param string $hook The hook to trigger.
	 * @param array $args Arguments to pass when the hook triggers.
	 * @param string $group The group to assign this job to.
	 * @param bool $unique Whether the action should be unique. It will not be scheduled if another pending or running action has the same hook and group parameters.
	 * @param int $priority Lower values take precedence over higher values. Defaults to 10, with acceptable values falling in the range 0-255.
	 *
	 * @return int The action ID. Zero if there was an error scheduling the action.
	 */
	public static function single( $timestamp, $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
		if ( self::available() ) {
			return as_schedule_single_action( $timestamp, $hook, $args, $group, $unique, $priority );
		}

		self::sync( $hook, $args, max( 0, $timestamp - time() ) );

		return - 1;
	}

	/**
	 * Schedule a recurring action
	 *
	 * @param int $timestamp When the first instance of the job will run.
	 * @param int $interval_in_seconds How long to wait between runs.
	 * @param string $hook The hook to trigger.
	 * @param array $args Arguments to pass when the hook triggers.
	 * @param string $group The group to assign this job to.
	 * @param bool $unique Whether the action should be unique. It will not be scheduled if another pending or running action has the same hook and group parameters.
	 * @param int $priority Lower values take precedence over higher values. Defaults to 10, with acceptable values falling in the range 0-255.
	 *
	 * @return int The action ID. Zero if there was an error scheduling the action.
	 */
	public static function recurring( $timestamp, $interval_in_seconds, $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
		return as_schedule_recurring_action( $timestamp, $interval_in_seconds, $hook, $args, $group, $unique, $priority );
	}

	/**
	 * Schedule an action that recurs on a cron-like schedule.
	 *
	 * @param int $timestamp The first instance of the action will be scheduled
	 *           to run at a time calculated after this timestamp matching the cron
	 *           expression. This can be used to delay the first instance of the action.
	 * @param string $schedule A cron-link schedule string.
	 * @param string $hook The hook to trigger.
	 * @param array $args Arguments to pass when the hook triggers.
	 * @param string $group The group to assign this job to.
	 * @param bool $unique Whether the action should be unique. It will not be scheduled if another pending or running action has the same hook and group parameters.
	 * @param int $priority Lower values take precedence over higher values. Defaults to 10, with acceptable values falling in the range 0-255.
	 *
	 * @return int The action ID. Zero if there was an error scheduling the action.
	 * @see http://en.wikipedia.org/wiki/Cron
	 */
	public static function cron( $timestamp, $schedule, $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
		return as_schedule_cron_action( $timestamp, $schedule, $hook, $args, $group, $unique, $priority );
	}

	/**
	 * Perform a sync action
	 *
	 * @param $hook
	 * @param $args
	 * @param $delay
	 *
	 * @return void
	 */
	protected static function sync( $hook, $args = array(), $delay = 0 ) {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			// Register to execute after the response is output
			register_shutdown_function( function () use ( $hook, $args, $delay ) {
				// Ensure that a response has been sent to the browser
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				}

				if ( $delay > 0 ) {
					sleep( $delay );
				}

				// Quietly performing tasks in the background
				do_action( $hook, ...$args );
			} );

			return;
		}

		if ( $delay > 0 ) {
			sleep( $delay );
		}

		do_action( $hook, ...$args );
	}

	/**
	 * Wrapper for as_next_scheduled_action
	 *
	 * @param $hook
	 * @param $args
	 * @param $group
	 *
	 * @return bool|int
	 */
	public static function next( $hook, $args = null, $group = '' ) {
		return as_next_scheduled_action( $hook, $args, $group );
	}

	/**
	 * Wrapper for as_has_scheduled_action
	 *
	 * @param $hook
	 * @param $args
	 * @param $group
	 *
	 * @return bool
	 */
	public static function has( $hook, $args = null, $group = '' ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) && ! function_exists( 'as_next_scheduled_action' ) ) {
			return false;
		}

		if ( function_exists( 'as_has_scheduled_action' ) ) {
			return as_has_scheduled_action( $hook, $args, $group );
		}

		return ( false !== as_next_scheduled_action( $hook, $args, $group ) );
	}

	/**
	 * Wrapper for as_unschedule_action
	 *
	 * @param $hook
	 * @param $args
	 * @param $group
	 *
	 * @return int|null
	 */
	public static function unschedule( $hook, $args = array(), $group = '' ) {
		return as_unschedule_action( $hook, $args, $group );
	}

	/**
	 * Wrapper for as_unschedule_all_actions
	 *
	 * @param $hook
	 * @param $args
	 * @param $group
	 *
	 * @return void
	 */
	public static function unscheduleAll( $hook, $args = array(), $group = '' ) {
		as_unschedule_all_actions( $hook, $args, $group );
	}
}