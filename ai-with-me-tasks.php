<?php
/**
 * Plugin Name:       AI With Me Tasks
 * Plugin URI:        https://ai-with-me.com
 * Description:       Lets AI clients keep a task list on this site: add, list, change, check off and delete tasks. An add-on for AI With Me.
 * Version:           0.1.1
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Requires Plugins:  ai-with-me
 * Author:            Seth Shoultes
 * Author URI:        https://sethshoultes.com
 * License:           GPL-2.0-or-later
 * Text Domain:       ai-with-me-tasks
 * Update URI:        https://ai-with-me.com/
 *
 * The shape of the Memory add-on's ai-with-me-memory.php.
 *
 * @package AIWithMeTasks
 */

defined( 'ABSPATH' ) || exit;

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'AI With Me Tasks needs PHP 8.1 or newer and has not loaded.', 'ai-with-me-tasks' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'AIWM_TASKS_FILE', __FILE__ );

require_once __DIR__ . '/src/Rules.php';
require_once __DIR__ . '/src/Tools.php';
require_once __DIR__ . '/src/Plugin.php';

\AIWithMeTasks\Plugin::boot();
