<?php
/** User documentation for the standalone Lite edition. */

namespace TaxoCommerce\TasksLite;

defined( 'ABSPATH' ) || exit;

final class User_Guide {
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to manage tasks.', 'taxocommerce-tasks-lite' ), '', array( 'response' => 403 ) );
        }
        $sections = array(
            array(
                __( 'Getting started', 'taxocommerce-tasks-lite' ),
                __( 'Install and activate this plugin from Plugins in WordPress. Open Tasks Lite in the administration menu. No additional plugin or external account is required.', 'taxocommerce-tasks-lite' ),
            ),
            array(
                __( 'Creating a task', 'taxocommerce-tasks-lite' ),
                __( 'Enter a title and an optional description. Choose priority and status, and set start and due dates if needed. Save the task to add it to your list.', 'taxocommerce-tasks-lite' ),
            ),
            array(
                __( 'Editing or deleting a task', 'taxocommerce-tasks-lite' ),
                __( 'Use Edit in the task list to change a task. Delete permanently removes the selected Lite task after confirmation. Deletion cannot be undone.', 'taxocommerce-tasks-lite' ),
            ),
            array(
                __( 'Statuses and dates', 'taxocommerce-tasks-lite' ),
                __( 'Tasks can be pending, in progress, blocked or completed. The due date cannot be earlier than the start date. You can filter the list by status.', 'taxocommerce-tasks-lite' ),
            ),
            array(
                __( 'Autocheck', 'taxocommerce-tasks-lite' ),
                __( 'The Autocheck tab validates essential components, database structure and access permissions without changing tasks. You can download its diagnostic report as JSON.', 'taxocommerce-tasks-lite' ),
            ),
            array(
                __( 'Privacy and your data', 'taxocommerce-tasks-lite' ),
                __( 'Tasks are private to this website and accessible only to administrators with the required permissions. Lite stores data in its own table; deactivating or uninstalling does not delete saved tasks.', 'taxocommerce-tasks-lite' ),
            ),
            array(
                __( 'Moving to Tasks Pro', 'taxocommerce-tasks-lite' ),
                __( 'The current Lite and Pro editions use separate task tables. Installing Pro does not automatically transfer Lite tasks; keep a database backup and do not delete Lite until a migration is available.', 'taxocommerce-tasks-lite' ),
            ),
        );
        echo '<section class="tctl-panel tctl-guide">';
        echo '<h2>' . esc_html__( 'User manual', 'taxocommerce-tasks-lite' ) . '</h2>';
        echo '<p class="description">' . esc_html__( 'Instructions for the free, independent task manager.', 'taxocommerce-tasks-lite' ) . '</p>';
        foreach ( $sections as $i => $section ) {
            echo '<section class="tctl-guide-section">';
            echo '<h3>' . esc_html( sprintf( '%d. %s', $i + 1, $section[0] ) ) . '</h3>';
            echo '<p>' . esc_html( $section[1] ) . '</p>';
            echo '</section>';
        }
        echo '</section>';
    }
}
