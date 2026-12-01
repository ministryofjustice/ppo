<?php

/*
 * Setup for front-end AJAX
 */

function ajax_scripts()
{
    enqueue_versioned_script('ppo-ajax', '/assets/js/ajax.js', ['jquery']);
    wp_localize_script('ppo-ajax', 'PPOAjax', array('ajaxurl' => admin_url('admin-ajax.php')));
}

add_action('wp_enqueue_scripts', 'ajax_scripts', 101);


function update_spreadsheet()
{
    global $wpdb;
    $table_name = $wpdb->prefix . 'death_spreadsheet';
    $paged = esc_sql($_POST['paged']);
    if ($paged > 1) {
        $page = ($paged - 1) * 50;
        $limit = "LIMIT " . $page;
    } else {
        $limit = "LIMIT 50";
    }
    $sql = "";

    if (isset($_POST['queryParams'])) {
        $params_json = $_POST['queryParams'];
        $params = json_decode(stripslashes($params_json), true);

        foreach ($params as $param) {
            if ($param['value'] != -1) {
                if (empty($sql)) {
                    $sql .= "WHERE ";
                }
                $sql .= esc_sql($param['key']) . " = '" . esc_sql($param['value']) . "'";
                if (end($params) != $param) {
                    $sql .= " AND ";
                }
            }
        }
    }
    $results = $wpdb->get_results("SELECT `case`, death, type, establishment, location, sex, age_group, ethnic_origin, stage FROM $table_name $sql $limit");
    if (count($results) > 0) {
        include(locate_template('templates/content-table.php'));
    } else {
        echo "<h2>No results found</h2>";
    }
    die();
}

add_action('wp_ajax_nopriv_update_spreadsheet', 'update_spreadsheet');
add_action('wp_ajax_update_spreadsheet', 'update_spreadsheet');

