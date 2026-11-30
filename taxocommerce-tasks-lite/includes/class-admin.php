<?php
/** Basic task administration. This class does not load or expose Pro modules. */

namespace TaxoCommerce\TasksLite;

defined( 'ABSPATH' ) || exit;

final class Admin {
    public static function register() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'admin_post_tctl_save_task', array( __CLASS__, 'handle_save' ) );
        add_action( 'admin_post_tctl_delete_task', array( __CLASS__, 'handle_delete' ) );
    }

    private static function allowed() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to manage tasks.', 'taxocommerce-tasks-lite' ), '', array( 'response' => 403 ) );
        }
    }

    public static function menu() {
        // Lite is deliberately independent and always has its own menu.
        add_menu_page(
            __( 'TaxoCommerce Tasks Lite', 'taxocommerce-tasks-lite' ),
            __( 'Tasks Lite', 'taxocommerce-tasks-lite' ),
            'manage_options',
            SLUG,
            array( __CLASS__, 'render' ),
            'dashicons-yes-alt',
            58
        );
    }

    public static function assets() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin route used only to load local assets.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( SLUG !== $page ) {
            return;
        }
        wp_enqueue_style( 'taxocommerce-tasks-lite', plugins_url( 'assets/admin.css', dirname( __DIR__ ) . '/taxocommerce-tasks-lite.php' ), array(), VERSION );
        wp_enqueue_script( 'taxocommerce-tasks-lite', plugins_url( 'assets/admin.js', dirname( __DIR__ ) . '/taxocommerce-tasks-lite.php' ), array(), VERSION, true );
    }

    public static function url( $args = array() ) {
        return add_query_arg( array_merge( array( 'page' => SLUG ), $args ), admin_url( 'admin.php' ) );
    }

    private static function redirect( $notice ) {
        wp_safe_redirect( self::url( array( 'tab' => 'tasks', 'notice' => $notice ) ) );
        exit;
    }

    public static function handle_save() {
        self::allowed();
        check_admin_referer( 'tctl_save_task' );
        $id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
        $result = Storage::save( $_POST, $id ); // Input sanitization and field allowlist are in Storage::parse_input().
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), esc_html__( 'Task not saved', 'taxocommerce-tasks-lite' ), array( 'response' => 400 ) );
        }
        self::redirect( 'saved' );
    }

    public static function handle_delete() {
        self::allowed();
        $id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
        check_admin_referer( 'tctl_delete_task_' . $id );
        $result = Storage::delete( $id );
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), esc_html__( 'Task not deleted', 'taxocommerce-tasks-lite' ), array( 'response' => 400 ) );
        }
        self::redirect( 'deleted' );
    }

    public static function render() {
        self::allowed();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'tasks';
        if ( ! in_array( $tab, array( 'tasks', 'manual', 'autocheck', 'pro' ), true ) ) {
            $tab = 'tasks';
        }
        echo '<div class="wrap tctl-admin">';
        Header::render();
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Tasks navigation', 'taxocommerce-tasks-lite' ) . '">';
        $tabs = array(
            'tasks' => __( 'Tasks', 'taxocommerce-tasks-lite' ),
            'manual' => __( 'User manual', 'taxocommerce-tasks-lite' ),
            'autocheck' => __( 'Autocheck', 'taxocommerce-tasks-lite' ),
            'pro' => __( 'Pro features', 'taxocommerce-tasks-lite' ),
        );
        foreach ( $tabs as $key => $label ) {
            $classes = 'nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' );
            $url = self::url( array( 'tab' => $key ) );
            echo '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        if ( 'tasks' === $tab ) {
            self::view_tasks();
        } elseif ( 'manual' === $tab ) {
            User_Guide::render();
        } elseif ( 'autocheck' === $tab ) {
            AutoCheck::render();
        } else {
            self::view_pro();
        }
        echo '</div>';
    }

    private static function notices() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a static read-only notice.
        $notice = isset( $_GET['notice'] ) && is_string( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
        $messages = array( 'saved' => __( 'Task saved.', 'taxocommerce-tasks-lite' ), 'deleted' => __( 'Task deleted.', 'taxocommerce-tasks-lite' ) );
        if ( isset( $messages[ $notice ] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
        }
    }

    private static function form( $editing ) {
        $id = $editing ? (int) $editing->id : 0;
        $fields = $editing ? (array) $editing : array();
        $get = static function ( $key, $default = '' ) use ( $fields ) {
            return isset( $fields[ $key ] ) ? (string) $fields[ $key ] : $default;
        };
        echo '<section class="tctl-panel"><h2>' . esc_html( $id ? __( 'Edit task', 'taxocommerce-tasks-lite' ) : __( 'New task', 'taxocommerce-tasks-lite' ) ) . '</h2>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tctl_save_task">';
        echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
        wp_nonce_field( 'tctl_save_task' );
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row"><label for="tctl-title">' . esc_html__( 'Title', 'taxocommerce-tasks-lite' ) . '</label></th><td><input id="tctl-title" name="title" type="text" required maxlength="255" class="regular-text" value="' . esc_attr( $get( 'title' ) ) . '"></td></tr>';
        echo '<tr><th scope="row"><label for="tctl-description">' . esc_html__( 'Description', 'taxocommerce-tasks-lite' ) . '</label></th><td><textarea id="tctl-description" name="description" rows="3" class="large-text">' . esc_textarea( $get( 'description' ) ) . '</textarea></td></tr>';
        self::select_row( 'tctl-priority', 'priority', __( 'Priority', 'taxocommerce-tasks-lite' ), Storage::priorities(), $get( 'priority', 'normal' ) );
        self::select_row( 'tctl-status', 'status', __( 'Status', 'taxocommerce-tasks-lite' ), Storage::statuses(), $get( 'status', 'pending' ) );
        self::date_row( 'start_date', 'tctl-start', __( 'Start date', 'taxocommerce-tasks-lite' ), $get( 'start_date' ) );
        self::date_row( 'due_date', 'tctl-due', __( 'Due date', 'taxocommerce-tasks-lite' ), $get( 'due_date' ) );
        echo '</tbody></table>';
        submit_button( $id ? __( 'Save changes', 'taxocommerce-tasks-lite' ) : __( 'Create task', 'taxocommerce-tasks-lite' ), 'primary', 'submit', false );
        if ( $id ) {
            echo ' <a class="button button-secondary" href="' . esc_url( self::url( array( 'tab' => 'tasks' ) ) ) . '">' . esc_html__( 'Cancel editing', 'taxocommerce-tasks-lite' ) . '</a>';
        }
        echo '</form></section>';
    }

    private static function select_row( $html_id, $name, $title, $options, $selected_value ) {
        echo '<tr><th scope="row"><label for="' . esc_attr( $html_id ) . '">' . esc_html( $title ) . '</label></th><td>';
        echo '<select id="' . esc_attr( $html_id ) . '" name="' . esc_attr( $name ) . '">';
        foreach ( $options as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '"' . selected( $selected_value, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></td></tr>';
    }

    private static function date_row( $name, $html_id, $title, $value ) {
        echo '<tr><th scope="row"><label for="' . esc_attr( $html_id ) . '">' . esc_html( $title ) . '</label></th>';
        echo '<td><input type="date" name="' . esc_attr( $name ) . '" id="' . esc_attr( $html_id ) . '" value="' . esc_attr( $value ) . '"></td></tr>';
    }

    private static function view_tasks() {
        self::notices();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only edit selector.
        $edit_id = isset( $_GET['edit'] ) && is_scalar( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
        $editing = $edit_id ? Storage::find( $edit_id ) : null;
        if ( $edit_id && ! $editing ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Task not found.', 'taxocommerce-tasks-lite' ) . '</p></div>';
        }
        self::form( $editing );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only task status filter.
        $status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
        if ( ! array_key_exists( $status, Storage::statuses() ) ) {
            $status = '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
        $page = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
        $per_page = 25;
        $total = Storage::count( $status );
        $pages = max( 1, (int) ceil( $total / $per_page ) );
        $page = min( $page, $pages );
        $rows = Storage::rows( $status, $page, $per_page );
        echo '<section class="tctl-panel"><div class="tctl-title-row"><h2>' . esc_html__( 'Tasks', 'taxocommerce-tasks-lite' ) . '</h2>';
        // translators: %d: Total number of private tasks matching the current filter.
        echo '<span class="tctl-count">' . esc_html( sprintf( __( 'Total tasks: %d', 'taxocommerce-tasks-lite' ), $total ) ) . '</span></div>';
        echo '<form method="get" class="tctl-filters">';
        echo '<input type="hidden" name="page" value="' . esc_attr( SLUG ) . '"><input type="hidden" name="tab" value="tasks">';
        echo '<label for="tctl-filter-status">' . esc_html__( 'Filter by status', 'taxocommerce-tasks-lite' ) . '</label> ';
        echo '<select name="status" id="tctl-filter-status"><option value="">' . esc_html__( 'All statuses', 'taxocommerce-tasks-lite' ) . '</option>';
        foreach ( Storage::statuses() as $value => $label ) {
            echo '<option value="' . esc_attr( $value ) . '"' . selected( $status, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select> <button type="submit" class="button">' . esc_html__( 'Filter', 'taxocommerce-tasks-lite' ) . '</button></form>';
        echo '<div class="tctl-table-wrap"><table class="widefat striped"><thead><tr>';
        foreach ( array( __( 'Title', 'taxocommerce-tasks-lite' ), __( 'Status', 'taxocommerce-tasks-lite' ), __( 'Priority', 'taxocommerce-tasks-lite' ), __( 'Start date', 'taxocommerce-tasks-lite' ), __( 'Due date', 'taxocommerce-tasks-lite' ), __( 'Actions', 'taxocommerce-tasks-lite' ) ) as $heading ) {
            echo '<th scope="col">' . esc_html( $heading ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if ( ! $rows ) {
            echo '<tr><td colspan="6">' . esc_html__( 'No tasks found.', 'taxocommerce-tasks-lite' ) . '</td></tr>';
        }
        foreach ( $rows as $task ) {
            $statuses = Storage::statuses();
            $priorities = Storage::priorities();
            $status_label = isset( $statuses[ $task->status ] ) ? $statuses[ $task->status ] : $task->status;
            $priority_label = isset( $priorities[ $task->priority ] ) ? $priorities[ $task->priority ] : $task->priority;
            $url = self::url( array( 'tab' => 'tasks', 'edit' => (int) $task->id ) );
            echo '<tr><td><strong>' . esc_html( $task->title ) . '</strong></td>';
            echo '<td>' . esc_html( $status_label ) . '</td><td>' . esc_html( $priority_label ) . '</td>';
            echo '<td>' . esc_html( $task->start_date ? $task->start_date : '—' ) . '</td>';
            echo '<td>' . esc_html( $task->due_date ? $task->due_date : '—' ) . '</td>';
            echo '<td><a href="' . esc_url( $url ) . '">' . esc_html__( 'Edit', 'taxocommerce-tasks-lite' ) . '</a> ';
            echo '<form class="tctl-inline-form" data-tctl-confirm="' . esc_attr__( 'Delete this task permanently?', 'taxocommerce-tasks-lite' ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="tctl_delete_task"><input type="hidden" name="id" value="' . esc_attr( (string) $task->id ) . '">';
            wp_nonce_field( 'tctl_delete_task_' . (int) $task->id );
            echo '<button type="submit" class="button-link-delete">' . esc_html__( 'Delete', 'taxocommerce-tasks-lite' ) . '</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
        if ( $pages > 1 ) {
            $base = add_query_arg( array( 'page' => SLUG, 'tab' => 'tasks', 'status' => $status, 'paged' => '%#%' ), admin_url( 'admin.php' ) );
            echo '<div class="tablenav"><div class="tablenav-pages">';
            echo wp_kses_post( paginate_links( array( 'base' => $base, 'current' => $page, 'total' => $pages ) ) );
            echo '</div></div>';
        }
        echo '</section>';
    }

    private static function view_pro() {
        echo '<section class="tctl-panel tctl-pro"><h2>' . esc_html__( 'Extend your task manager', 'taxocommerce-tasks-lite' ) . '</h2>';
        echo '<p>' . esc_html__( 'Tasks Lite includes unlimited manual tasks. Tasks Pro adds workflow tools for more complex teams and projects.', 'taxocommerce-tasks-lite' ) . '</p>';
        echo '<ul class="tctl-pro-list">';
        $features = array(
            __( 'Custom task categories', 'taxocommerce-tasks-lite' ),
            __( 'Assignment to WordPress users', 'taxocommerce-tasks-lite' ),
            __( 'Monthly calendar and schedule', 'taxocommerce-tasks-lite' ),
            __( 'Dashboard and advanced indicators', 'taxocommerce-tasks-lite' ),
            __( 'Advanced filters and task analysis', 'taxocommerce-tasks-lite' ),
            __( 'Technical manual', 'taxocommerce-tasks-lite' ),
            __( 'Code Check and advanced diagnostics', 'taxocommerce-tasks-lite' ),
        );
        foreach ( $features as $feature ) {
            echo '<li><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html( $feature ) . '</li>';
        }
        echo '</ul>';
        echo '<p><a class="button button-secondary" href="' . esc_url( 'https://asociacionfocazul.com/taxocommerce-tasks/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn about Tasks Pro', 'taxocommerce-tasks-lite' ) . ' <span class="dashicons dashicons-external" aria-hidden="true"></span></a></p>';
        echo '<p class="description">' . esc_html__( 'Pro is a separate product. This plugin never downloads or runs external code.', 'taxocommerce-tasks-lite' ) . '</p>';
        echo '</section>';
    }
}
