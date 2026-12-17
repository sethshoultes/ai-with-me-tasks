<?php
/**
 * Registers the tasks feature with AI With Me, or says why it cannot. The shape of the Memory add-on's
 * src/Plugin.php (boot, start, the contract check, register); the consent line is the cloud's Tasks box
 * (src/pages.ts TASKS_LINE), without its "Tasks:" lead, since core's Allow screen puts the label before it.
 *
 * @package AIWithMeTasks
 */

namespace AIWithMeTasks;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** The first feature contract version whose stores may declare more than 8 fields: the tasks have 13. */
	public const MIN_CORE_CONTRACT = 4;

	public static function boot(): void {
		add_action( 'plugins_loaded', array( self::class, 'start' ) );
	}

	/** On plugins_loaded. */
	public static function start(): void {
		self::register_updates();
		self::hook( self::core_contract() );
	}

	/**
	 * Joins core's signed update check, as Memory and Case Studies do. It does not depend on the
	 * feature contract, so a site whose core is too old for the feature still gets the update that may fix it. Core 0.1.x
	 * has a Checker without register_for and the wordpress.org build has none, so both are guarded; a refusal needs no
	 * message.
	 */
	private static function register_updates(): void {
		if ( class_exists( '\AIWithMe\Updates\Checker' ) && method_exists( '\AIWithMe\Updates\Checker', 'register_for' ) ) {
			\AIWithMe\Updates\Checker::register_for( AIWM_TASKS_FILE, 'ai-with-me-tasks', 'https://ai-with-me.com/updates/ai-with-me-tasks.json' );
		}
	}

	/** Hooks the registration when a core of this contract version can take it, else shows a notice and hooks nothing. */
	public static function hook( ?int $core_contract ): void {
		$problem = self::problem( $core_contract );
		if ( null !== $problem ) {
			add_action(
				'admin_notices',
				static function () use ( $problem ) {
					if ( current_user_can( 'activate_plugins' ) ) {
						printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $problem ) );
					}
				}
			);
			return;
		}
		add_action( 'aiwm_register_features', array( self::class, 'register' ) );
	}

	/** @return int|null The feature contract version of the AI With Me that is loaded, or null when it is not. */
	public static function core_contract(): ?int {
		return defined( 'AIWithMe\Features::CONTRACT' ) ? \AIWithMe\Features::CONTRACT : null;
	}

	/** What is wrong with a core of this contract version (null: not loaded), or null when it is new enough. */
	public static function problem( ?int $core_contract ): ?string {
		if ( null === $core_contract || $core_contract < self::MIN_CORE_CONTRACT ) {
			/* translators: %d: a feature contract version. */
			return sprintf( __( 'AI With Me Tasks needs an AI With Me with feature contract version %d or later, and has not added its feature. Install or update AI With Me.', 'ai-with-me-tasks' ), self::MIN_CORE_CONTRACT );
		}
		return null;
	}

	/** On aiwm_register_features. */
	public static function register(): void {
		\AIWithMe\Features::register(
			array(
				'id'         => Tools::FEATURE,
				'contract'   => self::MIN_CORE_CONTRACT,
				'label'      => __( 'Tasks', 'ai-with-me-tasks' ),
				'consent'    => __( 'Let this app see, add, change, check off and delete your tasks.', 'ai-with-me-tasks' ),
				'tools_file' => dirname( AIWM_TASKS_FILE ) . '/tools/tasks.tools.json',
				'tools'      => Tools::handlers(),
				'store'      => Rules::FIELDS,
			)
		);
	}
}
