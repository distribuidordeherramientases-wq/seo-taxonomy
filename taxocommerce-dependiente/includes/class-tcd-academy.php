<?php
defined('ABSPATH') || exit;

/**
 * Dependiente learning engine.
 *
 * Keeps the ten lessons but separates two auditable phases:
 * 1) freeze a lesson snapshot from the current catalogue;
 * 2) learn only from that immutable snapshot.
 *
 * The historical class name is kept for API compatibility with the first
 * standalone build. It is not exposed as a separate "Academia" service.
 */
final class TaxoCommerce_Dependiente_Academy {
    const CRON_HOOK='tcd_learning_tick';
    const STATE='tcd_learning_state';
    const LOG='tcd_learning_log';
    const LOCK='tcd_learning_tick_lock';
    const LOCK_TTL=300;
    const WATCHDOG='tcd_learning_watchdog_last';
    const LAST_TICK='tcd_learning_last_tick';
    const ADMIN_FALLBACK='tcd_learning_admin_fallback_last';
    const SCHEMA_OPTION='tcd_learning_schema_version';
    const SCHEMA_VERSION='3.0.0';

    public static function knowledge_table(){global $wpdb;return $wpdb->prefix.'tcd_knowledge';}
    public static function snapshots_table(){global $wpdb;return $wpdb->prefix.'tcd_lesson_snapshots';}
    public static function items_table(){global $wpdb;return $wpdb->prefix.'tcd_lesson_items';}

    public static function install(){
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $charset=$wpdb->get_charset_collate();
        $knowledge=self::knowledge_table();
        $snapshots=self::snapshots_table();
        $items=self::items_table();

        dbDelta("CREATE TABLE {$knowledge} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            lesson smallint(5) unsigned NOT NULL,
            source_type varchar(50) NOT NULL,
            source_id bigint(20) unsigned NOT NULL,
            signature char(64) NOT NULL,
            title text NOT NULL,
            context_json longtext NULL,
            status varchar(20) NOT NULL DEFAULT 'learned',
            reason text NULL,
            learned_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY unique_source (lesson,source_type,source_id),
            KEY lesson_status (lesson,status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$snapshots} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            run_id char(36) NOT NULL,
            lesson smallint(5) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'building',
            source_count bigint(20) unsigned NOT NULL DEFAULT 0,
            learned_count bigint(20) unsigned NOT NULL DEFAULT 0,
            unlearned_count bigint(20) unsigned NOT NULL DEFAULT 0,
            source_signature char(64) NULL,
            syllabus_json longtext NULL,
            created_at datetime NOT NULL,
            sealed_at datetime NULL,
            completed_at datetime NULL,
            PRIMARY KEY (id),
            UNIQUE KEY run_lesson (run_id,lesson),
            KEY lesson_status (lesson,status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$items} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            snapshot_id bigint(20) unsigned NOT NULL,
            lesson smallint(5) unsigned NOT NULL,
            sequence_no bigint(20) unsigned NOT NULL DEFAULT 0,
            source_type varchar(50) NOT NULL,
            source_id bigint(20) unsigned NOT NULL,
            source_key varchar(191) NULL,
            signature char(64) NOT NULL,
            title text NOT NULL,
            payload_json longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            reason text NULL,
            learned_at datetime NULL,
            PRIMARY KEY (id),
            UNIQUE KEY snapshot_source (snapshot_id,source_type,source_id),
            KEY snapshot_status (snapshot_id,status,id),
            KEY lesson_status (lesson,status)
        ) {$charset};");

        if(false===get_option(self::STATE,false)){
            add_option(self::STATE,self::initial_state(),'',false);
        }else{
            self::save(self::state());
        }
        update_option(self::SCHEMA_OPTION,self::SCHEMA_VERSION,false);
    }

    private static function maybe_upgrade(){
        if(self::SCHEMA_VERSION!==(string)get_option(self::SCHEMA_OPTION,''))self::install();
    }

    private static function initial_state(){
        return array(
            'status'=>'idle',
            'phase'=>'snapshot',
            'lesson'=>1,
            'snapshot_id'=>0,
            'snapshot_cursor'=>0,
            'learning_cursor'=>0,
            'processed'=>0,
            'learned'=>0,
            'unlearned'=>0,
            'run_id'=>'',
            'last_error'=>'',
            'last_message'=>'Preparado para L1-L10, construcción del Intérprete y mantenimiento continuo.',
            'updated_at'=>'',
            'load_last'=>array(),
            'identity_backfill_done'=>0,
            'identity_backfill_total'=>0,
            'individual_parent'=>array(),
            'individual_snapshots'=>array(),
            'individual_linguist_started'=>false,
        );
    }

    public static function state(){
        $raw=get_option(self::STATE,array());
        // Migrate the 0.1.x state without destroying its knowledge table.
        $state=wp_parse_args(is_array($raw)?$raw:array(),self::initial_state());
        if(empty($state['phase']))$state['phase']='snapshot';
        return $state;
    }

    public static function save($changes){
        $state=self::state();
        $stop=get_option('tcd_learning_stop','');
        if($stop && $stop===($state['run_id']??'') && 'running'===($changes['status']??''))return $state;
        $state=array_merge($state,(array)$changes);
        if($stop && $stop===($state['run_id']??''))$state['status']='stopped';
        $state['updated_at']=current_time('mysql');
        update_option(self::STATE,$state,false);
        // Delete obsolete 0.1.x stop marker once new state is active.
        delete_option('tcd_academy_stop');
        return $state;
    }

    public static function log($event,$context=array()){
        $rows=(array)get_option(self::LOG,array());
        $clean=array();
        foreach((array)$context as $key=>$value){
            $clean[sanitize_key((string)$key)]=is_scalar($value)?sanitize_text_field((string)$value):wp_json_encode($value);
        }
        $event=sanitize_key($event);
        $rows[]=array('at'=>gmdate('c'),'event'=>$event,'context'=>$clean);
        update_option(self::LOG,array_slice($rows,-150),false);

        $level=(false!==strpos($event,'error') || false!==strpos($event,'fatal'))?'ERROR':'INFO';
        self::trace($level,$event,$context);
    }

    public static function logs(){return (array)get_option(self::LOG,array());}

    private static function trace($level,$event,$context=array()){
        if(class_exists('TaxoCommerce_Dependiente_Learning_Log',false))TaxoCommerce_Dependiente_Learning_Log::write($level,$event,$context);
    }

    private static function trace_item($event,$item,$extra=array()){
        $item=is_array($item)?$item:array();
        $facts=(array)($item['facts']??array());
        $vocabulary=array();
        foreach((array)($facts['vocabulary']??array()) as $group=>$rows){
            $labels=array();
            foreach(array_slice((array)$rows,0,5) as $row){
                if(is_array($row))$labels[]=trim((string)($row['label']??$row['name']??$row['slug']??''));
            }
            $vocabulary[sanitize_key((string)$group)]=array_values(array_filter($labels));
        }
        $context=array(
            'source_type'=>sanitize_key((string)($item['source_type']??'')),
            'source_id'=>absint($item['source_id']??0),
            'source_key'=>sanitize_text_field((string)($item['source_key']??'')),
            'title'=>sanitize_text_field((string)($item['title']??'')),
            'signature'=>substr((string)($item['signature']??''),0,16),
            'fact_keys'=>array_keys($facts),
            'vocabulary'=>$vocabulary,
            'sku'=>(string)($facts['sku']??''),
            'categories'=>$facts['categories']??array(),
            'brands'=>$facts['brands']??array(),
            'body_bytes'=>strlen((string)($item['body']??'')),
        );
        self::trace('DEBUG',$event,array_merge($context,(array)$extra));
    }

    private static function exception_context($e){
        return array(
            'exception'=>is_object($e)?get_class($e):'unknown',
            'error'=>is_object($e)?substr((string)$e->getMessage(),0,1000):'',
            'file'=>is_object($e)?wp_basename((string)$e->getFile()):'',
            'line'=>is_object($e)?absint($e->getLine()):0,
            'trace'=>is_object($e)?substr((string)$e->getTraceAsString(),0,5000):'',
        );
    }

    private static function trace_db_error($operation,$table=''){
        global $wpdb;
        self::trace('ERROR','db_error',array(
            'operation'=>sanitize_key((string)$operation),
            'table'=>(string)$table,
            'db_error'=>substr((string)$wpdb->last_error,0,2000),
            'last_query'=>substr((string)$wpdb->last_query,0,3000),
        ));
    }

    /**
     * On the first activation only, begin bounded learning from this site's
     * published WooCommerce products. The caller must verify that the Academy
     * state did not exist before installation. Never adopt or reset legacy data.
     *
     * Existing sites and reactivations continue using the explicit Start button.
     */

    /**
     * Read only one published product, without altering the customer's catalog.
     * Starting L1-L10 in an entirely empty shop cannot complete L2/L4/L9.
     */
    public static function has_published_catalog_products() {
        if ( ! function_exists( 'post_type_exists' )
            || ! post_type_exists( 'product' )
            || ! function_exists( 'get_posts' ) ) {
            return false;
        }
        $products = get_posts( array(
            'post_type' => 'product',
            'post_status' => 'publish',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ) );
        return is_array( $products ) && ! empty( $products );
    }

    public static function start_first_install_catalog() {
        if ( ! self::has_published_catalog_products() ) {
            return false;
        }
        $state = self::state();
        if ( 'idle' !== (string) ( $state['status'] ?? '' ) || ! empty( $state['run_id'] ) ) {
            return false;
        }
        // The bounded read-only product check above is shared with manual start.
        // Refuse to start automatically if older knowledge/snapshots survive.
        // A missing state option is not proof that a database is new.
        global $wpdb;
        foreach ( array(
            self::knowledge_table(), self::snapshots_table(), self::items_table(),
            TaxoCommerce_Dependiente_Original_Interprete_DB::table(),
        ) as $table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- First-activation read of mutable local plugin tables; never reuse a stale cached answer.
            $existing = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table ) );
            if ( '' !== (string) $wpdb->last_error || null !== $existing ) {
                return false;
            }
        }
        if ( get_option( 'tcd_learning_stop', '' ) ) {
            return false;
        }
        $run = wp_generate_uuid4();
        self::save( array(
            'run_id' => $run,
            'status' => 'running',
            'phase' => 'snapshot',
            'last_error' => '',
            'last_message' => 'Aprendizaje inicial programado con los productos publicados de esta tienda.',
        ) );
        // Schedule only. No training or expensive catalogue scan in activation.
        self::queue( 5 );
        self::log( 'initial_catalog_learning_scheduled', array( 'source' => 'local_woocommerce_products' ) );
        return true;
    }

    public static function boot(){
        self::maybe_upgrade();
        add_action(self::CRON_HOOK,array(__CLASS__,'tick'));
        add_action('init',array(__CLASS__,'watchdog_running_process'));
        add_action('admin_post_tcd_academy_control',array(__CLASS__,'control'));
        add_action('admin_post_tcd_dependiente_export_json',array(__CLASS__,'export_json'));
    }

    public static function control(){
        if(!current_user_can('manage_woocommerce') && !current_user_can('manage_options'))wp_die('Permisos insuficientes.');
        check_admin_referer('tcd_academy_control');
        $action=isset($_POST['tcd_action'])?sanitize_key(wp_unslash($_POST['tcd_action'])):'';
        $state=self::state();
        $result='';

        // L1 learns categories even without products; later empty lessons
        // are recorded as skipped rather than blocking the whole curriculum.
        if('start_individual'===$action){
            $lesson=isset($_POST['lesson']) && is_scalar($_POST['lesson']) ? absint(wp_unslash($_POST['lesson'])) : 0;
            $result=self::start_individual($lesson);
        }elseif('exit_individual'===$action){
            $result=self::exit_individual();
        }elseif('thresholds'===$action){
            $values=isset($_POST['thresholds']) && is_array($_POST['thresholds'])
                ? map_deep(wp_unslash($_POST['thresholds']),'sanitize_text_field')
                : array();
            $saved=TaxoCommerce_Dependiente_Intelligence::set_quality_thresholds($values);
            if(is_wp_error($saved)){
                $result='thresholds_invalid';
                self::log('quality_thresholds_invalid',array('error'=>$saved->get_error_message()));
            }else{
                $result='thresholds_saved';
                self::log('quality_thresholds_saved',array(
                    'user_id'=>get_current_user_id(),'thresholds'=>$saved,
                ));
            }
        }elseif('accept_quality'===$action){
            $lesson=isset($_POST['lesson']) ? absint(wp_unslash($_POST['lesson'])) : 0;
            $snapshot_id=isset($_POST['snapshot_id']) ? absint(wp_unslash($_POST['snapshot_id'])) : 0;
            $snapshot=$lesson ? self::snapshot_for_lesson($lesson) : array();
            if(
                !in_array((string)($state['status']??''),array('error','stopped'),true)
                || 'quality'!==(string)($state['phase']??'')
                || $lesson!==absint($state['lesson']??0)
                || $snapshot_id!==absint($state['snapshot_id']??0)
                || $snapshot_id!==absint($snapshot['id']??0)
                || 'quality_failed'!==(string)($snapshot['status']??'')
            ){
                $result='quality_accept_rejected';
                self::log('quality_accept_rejected',array('lesson'=>$lesson,'reason'=>'invalid_current_state'));
            }else{
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keep acceptance, snapshot completion and staged knowledge promotion atomic.
                $transaction=$wpdb->query('START TRANSACTION');
                if(false===$transaction){
                    $result='quality_accept_rejected';
                    self::log('quality_accept_error',array('lesson'=>$lesson,'reason'=>'transaction_start_failed'));
                }else{
                    $accepted=TaxoCommerce_Dependiente_Intelligence::accept_failed_quality($lesson,$snapshot_id);
                    if(is_wp_error($accepted)){
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Undo the explicit acceptance atomically on failure.
                        $wpdb->query('ROLLBACK');
                        $result='quality_accept_rejected';
                        self::log('quality_accept_rejected',array('lesson'=>$lesson,'error'=>$accepted->get_error_message()));
                    }else{
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Update the existing, audited plugin-owned snapshot after explicit owner acceptance.
                    $updated=$wpdb->update(
                        self::snapshots_table(),
                        array('status'=>'completed','completed_at'=>current_time('mysql')),
                        array('id'=>$snapshot_id,'status'=>'quality_failed')
                    );
                    if(1!==$updated){
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back the quality decision and staged promotion if the snapshot cannot advance.
                        $wpdb->query('ROLLBACK');
                        $result='quality_accept_rejected';
                        self::log('quality_accept_error',array('lesson'=>$lesson,'reason'=>'snapshot_write_failed'));
                    }elseif(false===$wpdb->query('COMMIT')){ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Finalize atomic owner acceptance.
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Failed transaction must never leave a partial acceptance.
                        $wpdb->query('ROLLBACK');
                        $result='quality_accept_rejected';
                        self::log('quality_accept_error',array('lesson'=>$lesson,'reason'=>'transaction_commit_failed'));
                    }else{
                        TaxoCommerce_Dependiente_Intelligence::reset_quality_progress($lesson,$snapshot_id);
                        delete_option('tcd_learning_stop');
                        delete_option(self::WATCHDOG);
                        $next=$lesson+1;
                        if(!empty($state['individual_parent'])){
                            self::finish_individual($state,$snapshot_id,true);
                        }else{
                        self::save(array(
                            'lesson'=>$next,
                            'phase'=>$next<=10?'snapshot':'interpreter',
                            'snapshot_id'=>0,'snapshot_cursor'=>0,'learning_cursor'=>0,
                            'identity_backfill_done'=>0,'identity_backfill_total'=>0,
                            'status'=>'running','last_error'=>'',
                            'last_message'=>sprintf(
                                'L%d aceptada por el responsable: nota real %.1f%%, umbral configurado %.1f%%. Continúa L%d.',
                                $lesson,100*(float)$accepted['pass_any_ratio'],100*(float)$accepted['threshold'],$next
                            ),
                        ));
                        self::queue();
                        }
                        self::log('quality_accepted_by_owner',array(
                            'user_id'=>get_current_user_id(),
                            'lesson'=>$lesson,'snapshot_id'=>$snapshot_id,
                            'pass_any_ratio'=>$accepted['pass_any_ratio'],
                            'threshold'=>$accepted['threshold'],
                            'failed'=>$accepted['failed'],
                        ));
                        $result='quality_accepted';
                    }
                    }
                }
            }
        }elseif('priority'===$action){
            $priority=isset($_POST['priority'])?sanitize_text_field( wp_unslash( $_POST['priority'] ) ):'';
            $updated=TaxoCommerce_Dependiente_Load::set_priority($priority);
            if(is_wp_error($updated))self::log('priority_invalid',array('error'=>$updated->get_error_message()));
            else self::log('priority_saved',array('priority'=>$updated,'label'=>TaxoCommerce_Dependiente_Load::label($updated)));
        }elseif('stop'===$action && class_exists( 'TaxoCommerce_Dependiente_Continuous_Training', false ) && TaxoCommerce_Dependiente_Continuous_Training::busy()){
            $result='m12_busy';
        }elseif('stop'===$action){
            update_option('tcd_learning_stop',(string)$state['run_id'],false);
            self::save(array('status'=>'stopped','last_message'=>'Detenido: no se iniciarán más lotes; se conserva la foto fija y el progreso.'));
            // M11 and the Linguist share one lifecycle; preserve the internal course cursor.
            if(11===absint($state['lesson']??0) && class_exists('TaxoCommerce_Dependiente_Original_Linguista',false)){
                $ling=TaxoCommerce_Dependiente_Original_Linguista::state();
                if('running'===(string)($ling['status']??''))TaxoCommerce_Dependiente_Original_Linguista::process_control_stop();
            }
            wp_clear_scheduled_hook(self::CRON_HOOK);
            self::log('stopped',array('lesson'=>$state['lesson'],'phase'=>$state['phase']));
        }elseif('start'===$action && in_array($state['status'],array('idle','stopped','error','paused'),true)){
            $run=(string)($state['run_id']??'');
            if(!$run){
                self::clear_learning_tables();
                $run=wp_generate_uuid4();
                $state=self::initial_state();
                self::save($state);
            }

            $retry=array();
            $lesson=absint($state['lesson']??0);
            $snapshot=$lesson?self::snapshot_for_lesson($lesson):array();
            if(
                $snapshot
                && absint($state['snapshot_id']??0)===absint($snapshot['id']??0)
                && 'quality_failed'===(string)($snapshot['status']??'')
                && class_exists('TaxoCommerce_Dependiente_Intelligence',false)
                && method_exists('TaxoCommerce_Dependiente_Intelligence','prepare_quality_retry')
            ){
                $retry=TaxoCommerce_Dependiente_Intelligence::prepare_quality_retry($lesson,absint($snapshot['id']??0));
            }

            delete_option('tcd_learning_stop');
            delete_option(self::WATCHDOG);
            $message=$retry
                ? sprintf(
                    'Correcciones revisadas: %d fuentes releídas, %d casos reaprendidos. Reevaluando L%d sin reiniciar la formación.',
                    absint($retry['refreshed']??0),
                    absint($retry['relearned']??0),
                    $lesson
                )
                : 'Dependiente iniciado. Primero analizará la lección y cerrará su foto fija.';
            $changes=array('run_id'=>$run,'status'=>'running','last_error'=>'','last_message'=>$message);
            if($retry)$changes['phase']='quality';
            self::save($changes);
            self::queue();
            self::log('started',array('lesson'=>$state['lesson'],'phase'=>$state['phase'],'run'=>$run,'quality_retry'=>$retry));
        }elseif('restart'===$action && empty($state['individual_parent']) && in_array($state['status'],array('idle','stopped','error','completed'),true)){
            $m12_locked = false;
            try {
                $m12_locked = ! class_exists( 'TaxoCommerce_Dependiente_Continuous_Training', false ) || TaxoCommerce_Dependiente_Continuous_Training::acquire();
                if ( ! $m12_locked || ( class_exists( 'TaxoCommerce_Dependiente_Continuous_Training', false ) && TaxoCommerce_Dependiente_Continuous_Training::busy() ) ) {
                    $result = 'm12_busy';
                    self::log( 'restart_blocked_by_m12', array() );
                } else {
                    if ( class_exists( 'TaxoCommerce_Dependiente_Continuous_Training', false ) ) TaxoCommerce_Dependiente_Continuous_Training::stop();
                    self::clear_learning_tables();
                    delete_option('tcd_learning_stop');
                    delete_option(self::WATCHDOG);
                    self::save(array_merge(self::initial_state(),array('status'=>'running','run_id'=>wp_generate_uuid4())));
                    self::queue();
                    self::log('restarted');
                }
            } finally {
                if ( $m12_locked && class_exists( 'TaxoCommerce_Dependiente_Continuous_Training', false ) ) TaxoCommerce_Dependiente_Continuous_Training::release();
            }
        }
        $redirect=admin_url('admin.php?page=taxocommerce-dependiente');
        if($result)$redirect=add_query_arg('tcd_result',$result,$redirect);
        wp_safe_redirect($redirect);
        exit;
    }

    /** Individual lessons use a fresh run and preserve the original course
     * cursor. A new snapshot is never a full-course reset. */
    public static function individual_active() {
        return !empty(self::state()['individual_parent']);
    }

    private static function individual_lock() {
        $lock=(string)get_option(self::LOCK,'');
        $started=absint(explode(':',$lock,2)[0]);
        if($lock && (!$started || time()-$started>=self::LOCK_TTL)) self::release_lock_if_owned($lock);
        $owner=time().':'.wp_generate_uuid4();
        return add_option(self::LOCK,$owner,'',false)?$owner:'';
    }

    public static function can_start_individual($state=null) {
        $state=is_array($state)?$state:self::state();
        return empty($state['individual_parent']) && in_array((string)($state['status']??''),array('idle','stopped','error','completed','paused'),true);
    }

    public static function individual_state($state,$lesson,$run) {
        $parent=$state;
        $parent['individual_parent']=array();
        // Preserve learned material even if the first action was an isolated
        // lesson rather than the sequential course's Start button.
        if(empty($parent['run_id']))$parent['run_id']=wp_generate_uuid4();
        return array_merge(self::initial_state(),array(
            'run_id'=>$run,'lesson'=>$lesson,'phase'=>11===$lesson?'interpreter':'snapshot',
            'status'=>'running','individual_parent'=>$parent,
            'individual_snapshots'=>(array)($parent['individual_snapshots']??array()),
            'last_message'=>sprintf('L%d · formación individual. No se reinician las demás lecciones.',$lesson),
        ));
    }

    public static function start_individual($lesson) {
        $lesson=absint($lesson);
        if($lesson<1 || $lesson>11)return 'individual_rejected';
        $owner=self::individual_lock();
        if(!$owner)return 'individual_busy';
        $m12_locked=false;
        try{
            $state=self::state();
            if(!self::can_start_individual($state))return 'individual_busy';
            $m12_locked=!class_exists('TaxoCommerce_Dependiente_Continuous_Training',false)||TaxoCommerce_Dependiente_Continuous_Training::acquire();
            if(!$m12_locked || (class_exists('TaxoCommerce_Dependiente_Continuous_Training',false)&&TaxoCommerce_Dependiente_Continuous_Training::busy()))return 'm12_busy';
            if(class_exists('TaxoCommerce_Dependiente_Original_Linguista',false)&&'running'===(string)(TaxoCommerce_Dependiente_Original_Linguista::state()['status']??''))return 'individual_busy';
            wp_clear_scheduled_hook(self::CRON_HOOK);
            delete_option('tcd_learning_stop');
            delete_option(self::WATCHDOG);
            // The paused original quality checkpoint is deliberately rebuilt
            // if resumed, because a selected lesson may change its evidence.
            delete_option(TaxoCommerce_Dependiente_Intelligence::QUALITY_PROGRESS);
            delete_option(TaxoCommerce_Dependiente_Intelligence::L2_IDENTITY_BACKFILL);
            self::save(self::individual_state($state,$lesson,wp_generate_uuid4()));
            self::queue(1);
            self::log('individual_started',array('lesson'=>$lesson));
            return 'individual_started';
        }finally{
            if($m12_locked&&class_exists('TaxoCommerce_Dependiente_Continuous_Training',false))TaxoCommerce_Dependiente_Continuous_Training::release();
            self::release_lock_if_owned($owner);
        }
    }

    /** Return to the preserved parent course after just the selected lesson. */
    public static function individual_return_state($state,$snapshot_id,$completed) {
        $parent=(array)($state['individual_parent']??array());
        if(!$parent)return $state;
        $lesson=absint($state['lesson']??0);
        $map=(array)($parent['individual_snapshots']??array());
        if($snapshot_id && $lesson<=10)$map[$lesson]=absint($snapshot_id);
        $parent['individual_snapshots']=$map;
        $parent['individual_parent']=array();
        $parent['individual_linguist_started']=false;
        // A stopped sequential course may have been blocked on precisely the
        // lesson now completed independently. Advance its cursor, but do not
        // launch another lesson automatically.
        if($completed && in_array((string)($parent['status']??''),array('stopped','error','paused'),true) && $lesson===absint($parent['lesson']??0)){
            $next=$lesson+1;
            $parent=array_merge($parent,array('lesson'=>$next,'status'=>'stopped','phase'=>$next<=10?'snapshot':(11===$next?'interpreter':'maintenance'),'snapshot_id'=>0,'snapshot_cursor'=>0,'learning_cursor'=>0,'identity_backfill_done'=>0,'identity_backfill_total'=>0,'last_error'=>''));
        }
        $parent['last_message']=$completed
            ?sprintf('L%d · formación individual finalizada. El resto del curso se conserva.',$lesson)
            :sprintf('L%d · ejecución individual detenida; se conservan los registros y la auditoría sin aprobarla automáticamente.',$lesson);
        return $parent;
    }

    private static function finish_individual($state,$snapshot_id,$completed) {
        $parent=self::individual_return_state($state,$snapshot_id,$completed);
        delete_option('tcd_learning_stop');
        delete_option(self::WATCHDOG);
        wp_clear_scheduled_hook(self::CRON_HOOK);
        self::save($parent);
        self::log($completed?'individual_completed':'individual_exited',array('lesson'=>$state['lesson'],'snapshot_id'=>$snapshot_id));
    }

    public static function exit_individual() {
        $owner=self::individual_lock();
        if(!$owner)return 'individual_busy';
        try{
            $state=self::state();
            if(empty($state['individual_parent'])||'running'===(string)$state['status'])return 'individual_rejected';
            if(11===absint($state['lesson']??0)&&class_exists('TaxoCommerce_Dependiente_Original_Linguista',false))TaxoCommerce_Dependiente_Original_Linguista::process_control_stop();
            self::finish_individual($state,absint($state['snapshot_id']??0),false);
            return 'individual_exited';
        }finally{
            self::release_lock_if_owned($owner);
        }
    }

    private static function clear_learning_tables(){
        global $wpdb;
        foreach(array(self::knowledge_table(),self::items_table(),self::snapshots_table()) as $table){
            // Internal plugin tables. This never touches WooCommerce/WordPress source content.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
        }
        if(class_exists('TaxoCommerce_Dependiente_Intelligence'))TaxoCommerce_Dependiente_Intelligence::reset_modern_generated();
        if(class_exists('TaxoCommerce_Dependiente_Maintenance'))TaxoCommerce_Dependiente_Maintenance::deactivate();
    }

    public static function watchdog_running_process(){
        // WordPress cron is traffic-triggered: recover on ordinary visits too.
        $state=self::state();
        if('running'!==(string)($state['status']??''))return;

        $run=(string)($state['run_id']??'');
        if($run && get_option('tcd_learning_stop','')===$run)return;

        $now=time();
        $last=absint(get_option(self::WATCHDOG,0));
        if($last && ($now-$last)<15)return;
        update_option(self::WATCHDOG,$now,false);

        $lock=(string)get_option(self::LOCK,'');
        $lock_started=absint(explode(':',$lock,2)[0]);
        $lock_age=$lock_started?max(0,$now-$lock_started):0;
        if($lock && $lock_age<self::LOCK_TTL)return;

        $next=wp_next_scheduled(self::CRON_HOOK);
        $cron_repaired=false;
        if(!$next || $next<($now-15) || $next>($now+60)){
            wp_clear_scheduled_hook(self::CRON_HOOK);
            wp_schedule_single_event($now+1,self::CRON_HOOK);
            $cron_repaired=true;
        }

        self::trace('INFO','watchdog_wakeup',array(
            'lesson'=>absint($state['lesson']??0),
            'phase'=>(string)($state['phase']??''),
            'snapshot_cursor'=>absint($state['snapshot_cursor']??0),
            'learning_cursor'=>absint($state['learning_cursor']??0),
            'cron_repaired'=>$cron_repaired?1:0,
            'next_tick'=>wp_next_scheduled(self::CRON_HOOK)?:0,
            'lock_age'=>$lock_age,
        ));
    }

    /**
     * Recover a missing background worker while an authorized administrator
     * views the Academy. The worker is independent of other plugins.
     *
     * At most four standard, owner-locked ticks per admin request and 2 seconds
     * total; leave large catalogues and long quality tests to WP-Cron.
     */
    public static function admin_fallback_tick() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) return 0;
        $state = self::state();
        if ( 'running' !== (string) ( $state['status'] ?? '' )
            || absint( $state['lesson'] ?? 0 ) > 10
            || get_option( 'tcd_learning_stop', '' ) === (string) ( $state['run_id'] ?? '' ) ) return 0;

        $now = time();
        $last_tick = absint( get_option( self::LAST_TICK, 0 ) );
        $last_fallback = absint( get_option( self::ADMIN_FALLBACK, 0 ) );
        if ( ( $last_tick && $now - $last_tick < 12 )
            || ( $last_fallback && $now - $last_fallback < 12 ) ) return 0;
        update_option( self::ADMIN_FALLBACK, $now, false );

        $started = microtime( true );
        $ticks = 0;
        while ( $ticks < 4 && microtime( true ) - $started < 2.0 ) {
            $current = self::state();
            if ( 'running' !== (string) ( $current['status'] ?? '' )
                || absint( $current['lesson'] ?? 0 ) > 10
                || get_option( 'tcd_learning_stop', '' ) === (string) ( $current['run_id'] ?? '' ) ) break;
            // A concurrent worker owns its lock; do not spin on its queue.
            $lock = (string) get_option( self::LOCK, '' );
            $lock_started = absint( explode( ':', $lock, 2 )[0] );
            if ( $lock && $lock_started && time() - $lock_started < self::LOCK_TTL ) break;
            self::tick();
            ++$ticks;
        }
        if ( $ticks ) self::trace( 'INFO', 'admin_fallback_progress', array(
            'ticks' => $ticks, 'lesson' => absint( self::state()['lesson'] ?? 0 ),
        ) );
        return $ticks;
    }

    private static function queue($delay=null){
        if('running'!==self::state()['status'])return;
        $delay=null===$delay ? TaxoCommerce_Dependiente_Load::delay() : max(1,absint($delay));
        $now=time();
        $existing=wp_next_scheduled(self::CRON_HOOK);
        // A past-due event is not proof of a healthy queue. Replace it once.
        $repaired=$existing && $existing<$now-60;
        if($repaired)wp_clear_scheduled_hook(self::CRON_HOOK);
        if(!wp_next_scheduled(self::CRON_HOOK))wp_schedule_single_event($now+$delay,self::CRON_HOOK);
        $next=wp_next_scheduled(self::CRON_HOOK);
        self::trace('DEBUG','queue_scheduled',array(
            'delay'=>$delay,
            'already_scheduled'=>$existing?1:0,
            'cron_repaired'=>$repaired?1:0,
            'next_tick'=>$next?gmdate('c',$next):'none',
        ));
    }

    public static function tick(){
        $state=self::state();
        if('running'!==$state['status'] || get_option('tcd_learning_stop','')===$state['run_id']){
            self::trace('DEBUG','tick_skipped_state',array('status'=>$state['status']??'','stop'=>get_option('tcd_learning_stop','')?1:0));
            return;
        }
        self::trace('DEBUG','tick_enter',array(
            'lesson'=>absint($state['lesson']??0),
            'phase'=>(string)($state['phase']??''),
            'snapshot_cursor'=>absint($state['snapshot_cursor']??0),
            'learning_cursor'=>absint($state['learning_cursor']??0),
        ));
        $lock=(string)get_option(self::LOCK,'');
        $started=absint(explode(':',$lock,2)[0]);
        $lock_age=$started?max(0,time()-$started):self::LOCK_TTL;
        if($lock && $lock_age<self::LOCK_TTL){
            self::trace('DEBUG','tick_locked',array('lock_age'=>$lock_age,'retry_in'=>15));
            self::queue(15);
            return;
        }
        $owner=time().':'.wp_generate_uuid4();
        if(!add_option(self::LOCK,$owner,'',false)){
            // Expired locks (including legacy numeric locks) are removed only
            // if they still belong to the same worker. Never unlock a successor.
            if($lock && $lock_age>=self::LOCK_TTL && self::release_lock_if_owned($lock)){
                self::trace('WARN','stale_lock_recovered',array('lock_age'=>$lock_age));
                if(!add_option(self::LOCK,$owner,'',false)){
                    self::queue(15);
                    return;
                }
            }else{
                self::trace('DEBUG','tick_locked',array('lock_age'=>$lock_age,'retry_in'=>15));
                self::queue(15);
                return;
            }
        }
        self::trace('DEBUG','lock_acquired');
        update_option( self::LAST_TICK, time(), false );
        try{
            $current=self::state();
            if('running'===(string)$current['status'] && $current['run_id']===$state['run_id'] && get_option('tcd_learning_stop','')!==$current['run_id']) self::run_one($current);
        }finally{
            if(self::release_lock_if_owned($owner))self::trace('DEBUG','lock_released');
            else self::trace('WARN','lock_ownership_changed');
        }
    }

    private static function release_lock_if_owned($owner){
        global $wpdb;
        if(''===(string)$owner)return false;
        // Compare-and-delete prevents an expired worker from releasing a
        // newer worker's lock. A plain delete_option() is not owner-safe.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic owner-checked delete is essential to avoid releasing another worker's lock; the write cannot be cached.
        $deleted=$wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE option_name=%s AND option_value=%s',
            $wpdb->options,self::LOCK,(string)$owner
        ));
        if(1!==(int)$deleted)return false;
        wp_cache_delete(self::LOCK,'options');
        return true;
    }

    private static function run_one($state){
        $lesson=absint($state['lesson']);
        if(11===$lesson){
            // L11 runs the original linguistic curriculum under the Academy
            // scheduler and the same five-level CPU load policy as L1-L10.
            try {
                if(!empty($state['individual_parent']) && empty($state['individual_linguist_started'])){
                    $started=TaxoCommerce_Dependiente_Original_Linguista::process_control_start_from('',true);
                    if(is_wp_error($started))throw new RuntimeException($started->get_error_message());
                    self::save(array('individual_linguist_started'=>true));
                }
                $ling=TaxoCommerce_Dependiente_Original_Linguista::state();
                $status=(string)($ling['status']??'stopped');
                if('completed'===$status){
                    if(!empty($state['individual_parent'])){
                        self::finish_individual(self::state(),0,true);
                        return;
                    }
                    self::save(array('lesson'=>12,'phase'=>'maintenance','status'=>'running',
                        'last_error'=>'','last_message'=>'L11 · Formación lingüística completada.'));
                    self::log('l11_completed',array('progress'=>100));
                    self::queue();
                    return;
                }
                if('error'===$status){
                    self::save(array('status'=>'error','last_error'=>(string)($ling['last_error']??'Error lingüístico'),
                        'last_message'=>'L11 · Formación lingüística detenida por error.'));
                    return;
                }
                if('stopped'===$status && !TaxoCommerce_Dependiente_Original_Linguista::is_pending()){
                    self::trace('WARN','m11_linguist_stopped',array('last_message'=>(string)($ling['last_message']??'')));

                    $started=TaxoCommerce_Dependiente_Original_Linguista::process_control_start();
                    if(is_wp_error($started))throw new RuntimeException($started->get_error_message());
                    $ling=TaxoCommerce_Dependiente_Original_Linguista::state();
                    $status=(string)($ling['status']??'stopped');
                }
                if('running'===$status && TaxoCommerce_Dependiente_Original_Linguista::is_pending()){
                    $measure=TaxoCommerce_Dependiente_Load::begin();
                    $runtime=max(5,min(20,(int)(TaxoCommerce_Dependiente_Load::priority()*3)));
                    self::trace('INFO','m11_batch_started',array('linguist_lesson'=>(string)($ling['current_lesson']??''),'cursor'=>absint($ling['cursor']??0),'progress'=>TaxoCommerce_Dependiente_Original_Linguista::course_progress()));
                    TaxoCommerce_Dependiente_Original_Linguista::process_manager_slice($runtime,'dependiente_l11');
                    $after=TaxoCommerce_Dependiente_Original_Linguista::state();
                    self::trace('INFO','m11_batch_finished',array('linguist_lesson'=>(string)($after['current_lesson']??''),'cursor'=>absint($after['cursor']??0),'status'=>(string)($after['status']??''),'progress'=>TaxoCommerce_Dependiente_Original_Linguista::course_progress(),'error'=>(string)($after['last_error']??'')));
                    if('error'===(string)($after['status']??''))throw new RuntimeException((string)($after['last_error']??'Lingüista detenido por error.'));
                    $processed=max(0,absint($after['processed_total']??0)-absint($ling['processed_total']??0));
                    $load=TaxoCommerce_Dependiente_Load::finish($measure,$processed);
                    self::save(array('load_last'=>$load,'status'=>'running','last_error'=>'',
                        'last_message'=>sprintf('L11 · Comprensión lingüística: %d%% · %d aprendidas · %d rechazadas.',
                            TaxoCommerce_Dependiente_Original_Linguista::course_progress(),absint($after['learned_total']??0),absint($after['rejected_total']??0))));
                    self::queue(TaxoCommerce_Dependiente_Load::delay());
                    return;
                }
                self::trace('WARN','m11_linguist_not_running',array('status'=>$status,'lesson'=>(string)($ling['current_lesson']??''),'error'=>(string)($ling['last_error']??'')));
                self::save(array('status'=>'paused','last_message'=>'L11 · Formación lingüística pausada.'));
            }catch(Throwable $e){
                self::trace('ERROR','m11_exception',self::exception_context($e));
                self::save(array('status'=>'error','last_error'=>substr($e->getMessage(),0,400),
                    'last_message'=>'L11 · Error durante la formación lingüística.'));
            }
            return;
        }
        if(12===$lesson){
            $maintenance=TaxoCommerce_Dependiente_Maintenance::activate();
            self::save(array(
                'status'=>'completed','phase'=>'maintenance','last_error'=>'',
                'last_message'=>'M12 · Actualización continua activa. El curso L1-L10 y el Intérprete están completados.'
            ));
            self::log('maintenance_activated',$maintenance);
            return;
        }
        if($lesson>12){
            self::save(array('status'=>'completed','last_message'=>'Dependiente está aprendido y en mantenimiento continuo.'));
            return;
        }
        $measure=TaxoCommerce_Dependiente_Load::begin();
        $processed=0;
        self::trace('INFO','run_one_begin',array(
            'lesson'=>$lesson,
            'phase'=>(string)($state['phase']??''),
            'snapshot_id'=>absint($state['snapshot_id']??0),
            'snapshot_cursor'=>absint($state['snapshot_cursor']??0),
            'learning_cursor'=>absint($state['learning_cursor']??0),
            'batch'=>TaxoCommerce_Dependiente_Load::batch_size(),
        ));
        try{
            $backfill=empty($state['individual_parent'])?TaxoCommerce_Dependiente_Intelligence::backfill_next_missing($lesson):false;
            if(is_wp_error($backfill))throw new RuntimeException( esc_html( $backfill->get_error_message()) );
            if(is_array($backfill)){
                $processed=absint($backfill['count']??0);
                $load=TaxoCommerce_Dependiente_Load::finish($measure,$processed);
                self::save(array(
                    'load_last'=>$load,
                    'last_message'=>sprintf('Migración interna: L%d existente reevaluada y consolidada antes de continuar.',absint($backfill['lesson']??0))
                ));
                self::log('lesson_backfilled',array(
                    'lesson'=>absint($backfill['lesson']??0),
                    'count'=>$processed,
                    'pass_any_ratio'=>(float)($backfill['quality']['pass_any_ratio']??0),
                ));
                self::queue();
                return;
            }
            if('snapshot'===(string)$state['phase']){
                $processed=self::build_snapshot($state);
            }elseif('quality'===(string)$state['phase']){
                $processed=self::evaluate_quality($state);
            }else{
                $processed=self::learn_snapshot($state);
            }
            $load=TaxoCommerce_Dependiente_Load::finish($measure,$processed);
            self::save(array('load_last'=>$load));
            self::log('load_sample',array(
                'priority'=>$load['priority']??0,
                'batch'=>$load['batch']??0,
                'next_batch'=>$load['next_batch']??0,
                'cpu_percent'=>null===$load['cpu_percent']?'n/a':$load['cpu_percent'],
                'elapsed'=>$load['elapsed']??0,
                'memory_percent'=>null===$load['memory_percent']?'n/a':$load['memory_percent'],
            ));
        }catch(Throwable $e){
            $load=TaxoCommerce_Dependiente_Load::finish($measure,$processed);
            self::save(array('status'=>'error','load_last'=>$load,'last_error'=>substr($e->getMessage(),0,400),'last_message'=>'Dependiente detenido por error. La foto fija y el progreso se conservan.'));
            self::trace('ERROR','learning_exception',array_merge(
                array('lesson'=>$lesson,'phase'=>$state['phase'],'processed'=>$processed,'load'=>$load),
                self::exception_context($e)
            ));
            self::log('learning_error',array('lesson'=>$lesson,'phase'=>$state['phase'],'error'=>substr($e->getMessage(),0,240)));
            // El error ya queda registrado arriba en el log de aprendizaje y la traza diagnóstica.
        }
    }

    private static function ensure_snapshot($state){
        global $wpdb;
        $id=absint($state['snapshot_id']??0);
        if($id)return $id;
        $syllabus=TaxoCommerce_Dependiente_Sources::syllabus();
        $lesson=absint($state['lesson']);
        $definition=(array)($syllabus[$lesson]??array());
        $row=array(
            'run_id'=>(string)$state['run_id'],
            'lesson'=>$lesson,
            'status'=>'building',
            'source_count'=>0,
            'learned_count'=>0,
            'unlearned_count'=>0,
            'syllabus_json'=>wp_json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'created_at'=>current_time('mysql'),
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        if(false===$wpdb->insert(self::snapshots_table(),$row)){
            self::trace_db_error('snapshot_create',self::snapshots_table());
            throw new RuntimeException( esc_html( 'No se pudo crear la foto fija de L'.$lesson.'.') );
        }
        $id=(int)$wpdb->insert_id;
        self::save(array('snapshot_id'=>$id,'snapshot_cursor'=>0,'learning_cursor'=>0,'last_message'=>'L'.$lesson.': analizando fuentes para construir la foto fija.'));
        self::log('snapshot_started',array('lesson'=>$lesson,'snapshot_id'=>$id));
        return $id;
    }

    /** A genuine empty source is not a failed exam or a passed lesson. */
    private static function skip_empty_lesson( $state, $snapshot_id ) {
        global $wpdb;
        $lesson = absint( $state['lesson'] ?? 0 );
        $snapshot_id = absint( $snapshot_id );
        $when = current_time( 'mysql' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Store the authoritative per-run snapshot status immediately; do not cache mutable audit records.
        if ( false === $wpdb->update( self::snapshots_table(), array(
            'status' => 'skipped_empty',
            'source_count' => 0,
            'source_signature' => hash( 'sha256', '' ),
            'sealed_at' => $when,
            'completed_at' => $when,
        ), array( 'id' => $snapshot_id ) ) ) {
            self::trace_db_error( 'snapshot_skip_empty', self::snapshots_table() );
            throw new RuntimeException( 'No se pudo registrar la omisión de la lección vacía.' );
        }
        if(!empty($state['individual_parent'])){
            self::finish_individual($state,$snapshot_id,true);
            self::log('lesson_skipped_empty',array('lesson'=>$lesson,'snapshot_id'=>$snapshot_id));
            return 0;
        }
        $next = $lesson + 1;
        $next_label = $next <= 10 ? 'L' . $next : 'M11';
        self::save( array(
            'lesson' => $next,
            'phase' => $next <= 10 ? 'snapshot' : 'interpreter',
            'snapshot_id' => 0,
            'snapshot_cursor' => 0,
            'learning_cursor' => 0,
            'identity_backfill_done' => 0,
            'identity_backfill_total' => 0,
            'last_error' => '',
            'last_message' => sprintf( 'L%d · sin material; omitida, sin evaluación ni aprendizaje ficticio. Preparando %s.', $lesson, $next_label ),
        ) );
        self::log( 'lesson_skipped_empty', array(
            'lesson' => $lesson, 'snapshot_id' => $snapshot_id, 'next_lesson' => $next,
        ) );
        self::queue( 1 );
        return 0;
    }

    private static function build_snapshot($state){
        global $wpdb;
        $lesson=absint($state['lesson']);
        $run=(string)$state['run_id'];
        if(get_option('tcd_learning_stop','')===$run)return 0;
        $snapshot_id=self::ensure_snapshot($state);
        $state=self::state();
        $cursor=absint($state['snapshot_cursor']);
        $limit=TaxoCommerce_Dependiente_Load::batch_size();
        self::trace('INFO','source_batch_request',array('lesson'=>$lesson,'cursor'=>$cursor,'limit'=>$limit));
        $batch=TaxoCommerce_Dependiente_Sources::batch($lesson,$cursor,$limit);
        if(is_wp_error($batch)){
            self::trace('ERROR','source_batch_error',array('lesson'=>$lesson,'cursor'=>$cursor,'limit'=>$limit,'error'=>$batch->get_error_message()));
            throw new RuntimeException( esc_html( $batch->get_error_message()) );
        }
        self::trace('INFO','source_batch_read',array(
            'lesson'=>$lesson,'cursor'=>$cursor,'limit'=>$limit,
            'returned'=>count((array)($batch['items']??array())),
            'next_cursor'=>absint($batch['cursor']??0),'more'=>!empty($batch['more'])?1:0,
        ));

        $sequence=$cursor;
        foreach((array)$batch['items'] as $item){
            if(get_option('tcd_learning_stop','')===$run)return;
            $sequence++;
            self::trace_item('source_read',$item,array('sequence'=>$sequence,'snapshot_id'=>$snapshot_id));
            $payload=wp_json_encode($item,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $row=array(
                'snapshot_id'=>$snapshot_id,
                'lesson'=>$lesson,
                'sequence_no'=>$sequence,
                'source_type'=>sanitize_key((string)($item['source_type']??'')),
                'source_id'=>absint($item['source_id']??0),
                'source_key'=>sanitize_text_field((string)($item['source_key']??(($item['source_type']??'source').':'.absint($item['source_id']??0)))),
                'signature'=>sanitize_text_field((string)($item['signature']??hash('sha256',$payload))),
                'title'=>sanitize_text_field((string)($item['title']??'')),
                'payload_json'=>$payload,
                'status'=>'pending',
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            if(false===$wpdb->replace(self::items_table(),$row)){
                self::trace_db_error('snapshot_item_write',self::items_table());
                throw new RuntimeException( esc_html( 'No se pudo guardar una fuente en la foto fija de L'.$lesson.'.') );
            }
            self::trace('DEBUG','snapshot_write',array(
                'snapshot_id'=>$snapshot_id,'sequence'=>$sequence,
                'source_type'=>$row['source_type'],'source_id'=>$row['source_id'],
                'title'=>$row['title'],'payload_bytes'=>strlen($payload),'status'=>'pending',
            ));
        }

        $more=!empty($batch['more']);
        $next_cursor=$more?absint($batch['cursor']):$sequence;
        self::save(array(
            'snapshot_cursor'=>$next_cursor,
            'last_message'=>sprintf('L%d · foto fija: %d fuentes analizadas.',$lesson,$next_cursor),
        ));
        self::log('snapshot_batch',array('lesson'=>$lesson,'cursor'=>$next_cursor,'items'=>count((array)$batch['items'])));

        if($more){self::queue();return count((array)$batch['items']);}

        $items=self::items_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $count=absint($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE snapshot_id=%d",$items, $snapshot_id)));
        if ( $wpdb->last_error ) {
            self::trace_db_error( 'snapshot_count', $items );
            throw new RuntimeException( 'Error de base de datos al contabilizar la foto fija.' );
        }
        if ( 0 === $count ) return self::skip_empty_lesson( $state, $snapshot_id );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $signatures=$wpdb->get_col($wpdb->prepare("SELECT signature FROM %i WHERE snapshot_id=%d ORDER BY sequence_no ASC,id ASC",$items, $snapshot_id));
        $signature=hash('sha256',implode('|',array_map('strval',(array)$signatures)));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $wpdb->update(self::snapshots_table(),array(
            'status'=>'ready','source_count'=>$count,'source_signature'=>$signature,'sealed_at'=>current_time('mysql'),
        ),array('id'=>$snapshot_id));
        self::save(array(
            'phase'=>'learning','learning_cursor'=>0,
            'last_message'=>sprintf('L%d · foto fija cerrada con %d fuentes. Empieza el aprendizaje sobre esa foto.',$lesson,$count),
        ));
        self::log('snapshot_sealed',array('lesson'=>$lesson,'snapshot_id'=>$snapshot_id,'sources'=>$count,'signature'=>$signature));
        self::queue();
        return count((array)$batch['items']);
    }

    private static function learn_snapshot($state){
        global $wpdb;
        $lesson=absint($state['lesson']);
        $snapshot_id=absint($state['snapshot_id']);
        if(!$snapshot_id)throw new RuntimeException( esc_html( 'Falta la foto fija de L'.$lesson.'.') );
        $run=(string)$state['run_id'];
        $items=self::items_table();
        $limit=TaxoCommerce_Dependiente_Load::batch_size();
        self::trace('INFO','knowledge_batch_request',array(
            'snapshot_id'=>$snapshot_id,'lesson'=>$lesson,'limit'=>$limit,
            'after_sequence'=>absint($state['learning_cursor']??0),
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE snapshot_id=%d AND status='pending' ORDER BY sequence_no ASC,id ASC LIMIT %d",
            $items, $snapshot_id,$limit
        ),ARRAY_A);
        if($wpdb->last_error)self::trace_db_error('knowledge_batch_read',$items);
        self::trace('INFO','knowledge_batch_read',array(
            'snapshot_id'=>$snapshot_id,'lesson'=>$lesson,'returned'=>count((array)$rows),
            'first_sequence'=>$rows?absint($rows[0]['sequence_no']??0):0,
            'last_sequence'=>$rows?absint($rows[count($rows)-1]['sequence_no']??0):0,
        ));

        if(!$rows){
            TaxoCommerce_Dependiente_Intelligence::reset_quality_progress($lesson,$snapshot_id);
            self::save(array(
                'phase'=>'quality',
                'last_message'=>sprintf('L%d · aprendizaje terminado. Preparando examen de calidad.',$lesson),
            ));
            self::log('quality_started',array('lesson'=>$lesson,'snapshot_id'=>$snapshot_id));
            self::queue();
            return 0;
        }

        $learned=0;$unlearned=0;$last=absint($state['learning_cursor']);
        foreach($rows as $row){
            if(get_option('tcd_learning_stop','')===$run)return $learned+$unlearned;
            $item=json_decode((string)$row['payload_json'],true);
            $item=is_array($item)?$item:array();
            self::trace_item('learning_item_read',$item,array(
                'snapshot_row_id'=>absint($row['id']??0),
                'sequence'=>absint($row['sequence_no']??0),
                'payload_bytes'=>strlen((string)($row['payload_json']??'')),
            ));
            $reason=TaxoCommerce_Dependiente_Sources::validate_snapshot($item);
            $status=$reason?'unlearned':'learned';
            self::trace($reason?'WARN':'DEBUG','learning_validation',array(
                'sequence'=>absint($row['sequence_no']??0),
                'source_type'=>(string)($row['source_type']??''),
                'source_id'=>absint($row['source_id']??0),
                'status'=>$status,'reason'=>$reason,
            ));
            $knowledge=array(
                'lesson'=>$lesson,
                'source_type'=>sanitize_key((string)$row['source_type']),
                'source_id'=>absint($row['source_id']),
                'signature'=>(string)$row['signature'],
                'title'=>(string)$row['title'],
                'context_json'=>wp_json_encode((array)($item['facts']??array()),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'status'=>$status,
                'reason'=>$reason,
                'learned_at'=>current_time('mysql'),
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            $individual=!empty($state['individual_parent']);
            $written=$individual?self::upsert_maintenance_item($lesson,$item):$wpdb->replace(self::knowledge_table(),$knowledge);
            if(false===$written){
                self::trace_db_error('knowledge_write',self::knowledge_table());
                throw new RuntimeException( esc_html( 'Error al guardar conocimiento de L'.$lesson.'.') );
            }
            self::trace('INFO','knowledge_write',array(
                'lesson'=>$lesson,'sequence'=>absint($row['sequence_no']??0),
                'source_type'=>$knowledge['source_type'],'source_id'=>$knowledge['source_id'],
                'title'=>$knowledge['title'],'status'=>$status,'reason'=>$reason,
                'context_bytes'=>strlen((string)$knowledge['context_json']),
            ));
            if('learned'===$status && class_exists('TaxoCommerce_Dependiente_Intelligence')){
                self::trace('DEBUG','intelligence_learn_begin',array(
                    'lesson'=>$lesson,'source_type'=>$knowledge['source_type'],'source_id'=>$knowledge['source_id'],
                ));
                TaxoCommerce_Dependiente_Intelligence::learn_item($lesson,$item,$snapshot_id,$individual);
                self::trace('DEBUG','intelligence_learn_end',array(
                    'lesson'=>$lesson,'source_type'=>$knowledge['source_type'],'source_id'=>$knowledge['source_id'],
                ));
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            if(false===$wpdb->update($items,array('status'=>$status,'reason'=>$reason,'learned_at'=>current_time('mysql')),array('id'=>absint($row['id'])))){
                self::trace_db_error('snapshot_item_mark',$items);
            }
            $last=absint($row['sequence_no']);
            if($reason)$unlearned++;else $learned++;
        }

        $snapshot=self::snapshot($snapshot_id);
        $new_learned=absint($snapshot['learned_count']??0)+$learned;
        $new_unlearned=absint($snapshot['unlearned_count']??0)+$unlearned;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        if(false===$wpdb->update(self::snapshots_table(),array(
            'status'=>'learning',
            'learned_count'=>$new_learned,
            'unlearned_count'=>$new_unlearned,
        ),array('id'=>$snapshot_id))){
            self::trace_db_error('snapshot_progress_write',self::snapshots_table());
        }
        self::trace('INFO','learning_progress',array(
            'snapshot_id'=>$snapshot_id,'lesson'=>$lesson,
            'batch_learned'=>$learned,'batch_unlearned'=>$unlearned,
            'learned_total'=>$new_learned,'unlearned_total'=>$new_unlearned,
            'snapshot_total'=>absint($snapshot['source_count']??0),
            'cursor'=>$last,
        ));

        self::save(array(
            'learning_cursor'=>$last,
            'processed'=>absint($state['processed'])+$learned+$unlearned,
            'learned'=>absint($state['learned'])+$learned,
            'unlearned'=>absint($state['unlearned'])+$unlearned,
            'last_message'=>sprintf('L%d · aprendizaje: +%d aprendidos, +%d no aprendidos.',$lesson,$learned,$unlearned),
        ));
        self::log('learning_batch',array('lesson'=>$lesson,'snapshot_id'=>$snapshot_id,'cursor'=>$last,'learned'=>$learned,'unlearned'=>$unlearned));
        self::queue();
        return count($rows);
    }

    private static function evaluate_quality($state){
        global $wpdb;
        $lesson=absint($state['lesson']);
        $snapshot_id=absint($state['snapshot_id']);
        $snapshot=self::snapshot($snapshot_id);
        $learned=absint($snapshot['learned_count']??0);
        if($learned<1)throw new RuntimeException( esc_html( 'L'.$lesson.' no tiene ninguna fuente aprendida; no se considera completada.') );

        if(
            2===$lesson
            && method_exists('TaxoCommerce_Dependiente_Intelligence','l2_identity_backfill_step')
        ){
            $identity=TaxoCommerce_Dependiente_Intelligence::l2_identity_backfill_step($snapshot_id);
            if(is_wp_error($identity))throw new RuntimeException( esc_html( $identity->get_error_message()) );

            $identity_done=absint($identity['processed']??0);
            $identity_total=absint($identity['total']??0);
            self::save(array(
                'identity_backfill_done'=>$identity_done,
                'identity_backfill_total'=>$identity_total,
            ));

            if(empty($identity['done'])){
                $percent=$identity_total>0 ? round(100*$identity_done/$identity_total,1) : 0;
                self::save(array(
                    'last_message'=>sprintf(
                        'L2 · preparando memoria de identidad desde la foto fija: %d / %d productos · %.1f%%.',
                        $identity_done,$identity_total,$percent
                    ),
                ));
                self::log('l2_identity_backfill_progress',array(
                    'snapshot_id'=>$snapshot_id,
                    'processed'=>$identity_done,
                    'total'=>$identity_total,
                    'remaining'=>absint($identity['remaining']??0),
                    'batch'=>absint($identity['batch']??0),
                    'written'=>absint($identity['written']??0),
                    'percent'=>$percent,
                ));
                self::queue();
                return max(1,absint($identity['batch']??1));
            }

            if($identity_total>0 && $identity_done>0){
                self::log('l2_identity_backfill_completed',array(
                    'snapshot_id'=>$snapshot_id,
                    'processed'=>$identity_done,
                    'total'=>$identity_total,
                ));
            }
        }

        $step=TaxoCommerce_Dependiente_Intelligence::quality_step($lesson,$snapshot_id);
        if(is_wp_error($step))throw new RuntimeException( esc_html( $step->get_error_message()) );

        if(empty($step['done'])){
            $evaluated=absint($step['evaluated']??0);
            $total=absint($step['total']??0);
            $percent=(float)($step['percent']??0);
            self::save(array(
                'last_message'=>sprintf(
                    2 === $lesson ? 'L%d · auditoría de inventario: %d / %d casos evaluados · %.1f%% · íntegros %d · fallos provisionales %d.' : 'L%d · examen de calidad: %d / %d casos evaluados · %.1f%% · Top8 provisional %d · fallos provisionales %d.',
                    $lesson,$evaluated,$total,$percent,absint($step['pass_top8']??0),absint($step['failed']??0)
                ),
            ));
            self::log('quality_progress',array(
                'lesson'=>$lesson,'snapshot_id'=>$snapshot_id,'evaluated'=>$evaluated,'total'=>$total,
                'percent'=>$percent,'top1'=>absint($step['pass_top1']??0),'top3'=>absint($step['pass_top3']??0),
                'top8'=>absint($step['pass_top8']??0),'failed'=>absint($step['failed']??0),
            ));
            self::queue(1);
            return max(1,absint($step['batch_evaluated']??1));
        }

        $quality=(array)($step['report']??array());
        if(empty($step['passed'])){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            $wpdb->update(self::snapshots_table(),array('status'=>'quality_failed'),array('id'=>$snapshot_id));
            throw new RuntimeException( esc_html( sprintf(
                'L%d no supera el control de calidad: %.1f%%, mínimo %.1f%%.',
                $lesson,100*(float)($quality['pass_any_ratio']??0),100*(float)($quality['threshold']??0)
            ) ) );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $wpdb->update(self::snapshots_table(),array(
            'status'=>'completed','completed_at'=>current_time('mysql'),
        ),array('id'=>$snapshot_id));
        if(!empty($state['individual_parent'])){
            self::finish_individual($state,$snapshot_id,true);
            self::log('lesson_completed',array('lesson'=>$lesson,'snapshot_id'=>$snapshot_id,'pass_any_ratio'=>(float)($quality['pass_any_ratio']??0)));
            return max(1,absint($step['batch_evaluated']??1));
        }
        $next=$lesson+1;
        self::save(array(
            'lesson'=>$next,'phase'=>$next<=10?'snapshot':'interpreter','snapshot_id'=>0,'snapshot_cursor'=>0,'learning_cursor'=>0,
            'identity_backfill_done'=>0,'identity_backfill_total'=>0,
            'status'=>'running',
            'last_message'=>$next<=10
                ? sprintf('L%d superada con %.1f%%. Preparando L%d.',$lesson,100*(float)($quality['pass_any_ratio']??0),$next)
                : sprintf('L10 superada con %.1f%%. Preparando M11 · Intérprete.',100*(float)($quality['pass_any_ratio']??0)),
        ));
        self::log('lesson_completed',array(
            'lesson'=>$lesson,'snapshot_id'=>$snapshot_id,'sources'=>absint($snapshot['source_count']??0),
            'learned'=>$learned,'unlearned'=>absint($snapshot['unlearned_count']??0),
            'pass_any_ratio'=>(float)($quality['pass_any_ratio']??0),
            'pass_top1'=>absint($quality['pass_top1']??0),
            'pass_top3'=>absint($quality['pass_top3']??0),
        ));
        self::queue();
        return max(1,absint($step['batch_evaluated']??1));
    }

    private static function snapshot($id){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',self::snapshots_table(),absint($id)),ARRAY_A);
        return is_array($row)?$row:array();
    }

    public static function snapshots(){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        return (array)$wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY lesson ASC,id DESC',self::snapshots_table()),ARRAY_A);
    }

    public static function snapshot_for_lesson($lesson){
        global $wpdb;
        $state=self::state();
        $lesson=absint($lesson);
        $selected=!empty($state['individual_parent']) && $lesson===absint($state['lesson']??0);
        $course=!empty($state['individual_parent']) && !$selected ? $state['individual_parent'] : $state;
        $run=(string)($course['run_id']??'');
        if(!$run)return array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the selected run's real snapshot.
        $row=$wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE run_id=%s AND lesson=%d ORDER BY id DESC LIMIT 1',
            self::snapshots_table(),$run,$lesson
        ),ARRAY_A);
        $row=is_array($row)?$row:array();
        if($selected)return $row;
        $override=absint($state['individual_snapshots'][$lesson]??0);
        $current=absint($course['lesson']??0)===$lesson && absint($course['snapshot_id']??0)===absint($row['id']??0) && !empty($row);
        if(!$current && $override>absint($row['id']??0)){
            $new=self::snapshot($override);
            if(absint($new['lesson']??0)===$lesson)return $new;
        }
        return $row;
    }

    public static function counts(){
        global $wpdb;$table=self::knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        return (array)$wpdb->get_results($wpdb->prepare( "SELECT lesson,status,COUNT(*) total FROM %i GROUP BY lesson,status ORDER BY lesson,status", $table ),ARRAY_A);
    }

    public static function upsert_maintenance_item($lesson,$item){
        global $wpdb;
        $lesson=absint($lesson);
        if(!$lesson || !is_array($item))return false;
        $reason=TaxoCommerce_Dependiente_Sources::validate_snapshot($item);
        $row=array(
            'lesson'=>$lesson,
            'source_type'=>sanitize_key((string)($item['source_type']??'')),
            'source_id'=>absint($item['source_id']??0),
            'signature'=>sanitize_text_field((string)($item['signature']??'')),
            'title'=>sanitize_text_field((string)($item['title']??'')),
            'context_json'=>wp_json_encode((array)($item['facts']??array()),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'status'=>$reason?'unlearned':'learned',
            'reason'=>$reason,
            'learned_at'=>current_time('mysql'),
        );
        if(!$row['source_id'] || !$row['source_type'])return false;

        // REPLACE deletes and re-inserts the row, changing its auto-increment
        // ID. Quality sampling used that ID and therefore drifted after a
        // retry. Preserve identity while refreshing the source snapshot.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        $existing_id=absint($wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE lesson=%d AND source_type=%s AND source_id=%d LIMIT 1',
            self::knowledge_table(),$lesson,$row['source_type'],$row['source_id']
        )));
        if ( $wpdb->last_error ) return false;
        if($existing_id){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            return false!==$wpdb->update(self::knowledge_table(),$row,array('id'=>$existing_id));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
        return false!==$wpdb->insert(self::knowledge_table(),$row);
    }

    public static function export_url($lesson=0){
        return wp_nonce_url(
            add_query_arg(array('action'=>'tcd_dependiente_export_json','lesson'=>absint($lesson)),admin_url('admin-post.php')),
            'tcd_dependiente_export_json'
        );
    }

    public static function export_json(){
        if(!current_user_can('manage_woocommerce') && !current_user_can('manage_options'))wp_die('Permisos insuficientes.');
        check_admin_referer('tcd_dependiente_export_json');
        $lesson=isset($_GET['lesson'])?absint(wp_unslash($_GET['lesson'])):0;
        if($lesson>10)$lesson=0;
        $state=self::state();
        $filename=$lesson?'dependiente_l'.$lesson.'_'.gmdate('Ymd_His').'.json':'dependiente_aprendizaje_'.gmdate('Ymd_His').'.json';
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');

        echo '{"schema":{"name":"taxocommerce_dependiente_learning","version":2},';
        echo '"exported_at":'.wp_json_encode(gmdate('c')).',';
        echo '"run_id":'.wp_json_encode((string)($state['run_id']??'')).',';
        echo '"state":'.wp_json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).',';
        echo '"lessons":[';
        $first_lesson=true;
        $from=$lesson?:1;$to=$lesson?:10;
        for($no=$from;$no<=$to;$no++){
            $snapshot=self::snapshot_for_lesson($no);
            if(!$snapshot)continue;
            if(!$first_lesson)echo ',';
            $first_lesson=false;
            $syllabus=json_decode((string)$snapshot['syllabus_json'],true);
            echo '{"lesson":'.esc_html( (string) absint( $no ) ).',"syllabus":'.wp_json_encode($syllabus,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).',';
            $meta=$snapshot;unset($meta['syllabus_json']);
            $quality=class_exists('TaxoCommerce_Dependiente_Intelligence',false)?TaxoCommerce_Dependiente_Intelligence::quality_for_lesson($no):array();
            $quality_report=array();
            if($quality){
                $quality_report=json_decode((string)($quality['report_json']??''),true);
                $quality_report=is_array($quality_report)?$quality_report:array();
            }
            echo '"snapshot":'.wp_json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).',';
            echo '"quality":'.wp_json_encode(array(
                'summary'=>$quality,
                'report'=>$quality_report,
            ),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).',"items":[';
            self::stream_snapshot_items(absint($snapshot['id']));
            echo ']}';
        }
        echo ']}';
        exit;
    }

    private static function stream_snapshot_items($snapshot_id){
        global $wpdb;
        $table=self::items_table();
        $last=0;$first=true;
        do{
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy updates or inspects mutable plugin-owned lesson/snapshot tables; direct $wpdb is required and live state must not be cached.
            $rows=$wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE snapshot_id=%d AND id>%d ORDER BY id ASC LIMIT 200",
                $table, $snapshot_id,$last
            ),ARRAY_A);
            foreach((array)$rows as $row){
                $last=absint($row['id']);
                $payload=json_decode((string)$row['payload_json'],true);
                $out=array(
                    'id'=>$last,
                    'sequence_no'=>absint($row['sequence_no']),
                    'source'=>array(
                        'type'=>(string)$row['source_type'],'id'=>absint($row['source_id']),
                        'key'=>(string)$row['source_key'],'title'=>(string)$row['title'],
                        'signature'=>(string)$row['signature'],
                    ),
                    'material'=>$payload,
                    'result'=>array(
                        'status'=>(string)$row['status'],
                        'reason'=>(string)$row['reason'],
                        'learned_at'=>$row['learned_at']?:null,
                    ),
                );
                if(!$first)echo ',';
                $first=false;
                echo wp_json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            }
        }while(count((array)$rows)===200);
    }
}
