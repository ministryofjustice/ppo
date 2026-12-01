<?php

/*
 * Document type archive (taxonomy-document_type.php)
 *
 * Sorting, filtering and pagination are done server side on the main query,
 * driven by query string parameters:
 *
 *   ?sort=<sort>&dir=asc|desc      sort control (see ppo_doc_archive_config())
 *   ?f-<filter>=<value>            single value filters
 *   ?f-case-type[]=<id>            multi value (checkbox) filter
 *   /page/<n>/                     standard WordPress pagination
 *
 * Filter params are prefixed with "f-" because several filter names
 * (fii-death-type, case-type, establishment) are also public WordPress
 * query vars and would otherwise alter the main query.
 */

define('PPO_DOC_ARCHIVE_PER_PAGE', 60);

/**
 * Sort/filter controls available for each document type.
 */
function ppo_doc_archive_config($doc_type)
{
    $config = array(
        'fallback' => array(
            'filters' => array(
                'document-date' => 'years' // TODO: Make this automatic based on data
            ),
            'sort' => array('date'),
            'default' => 'date'
        ),
        'learning-lessons-reports' => array(
            'filters' => array(
                'document-date' => 'years', // TODO: Make this automatic based on data
                'case-type' => 'all',
            ),
            'sort' => array('date'),
            'default' => 'date'
        ),
        'fii-report' => array(
            'filters' => array(
                'establishment-type' => 'all', // Provides all taxonomy values for the filter
                'fii-death-type' => 'all',
                'fii-gender' => 'all',
                'fii-age' => 'all',
                'establishment' => 'autocomplete'
            ),
            'sort' => array('website-date', 'date-of-death'),
            'default' => 'website-date'
        )
    );

    return isset($config[$doc_type]) ? $config[$doc_type] : $config['fallback'];
}

/**
 * Meta key each sort control orders by.
 */
function ppo_doc_archive_sort_meta_key($sort)
{
    return ($sort === 'date-of-death') ? 'fii-death-date' : 'document-date';
}

/**
 * Current document type slug for the queried term.
 */
function ppo_doc_archive_doc_type()
{
    $term = get_queried_object();
    return ($term instanceof WP_Term) ? $term->slug : '';
}

/**
 * Read and sanitise the sort/filter state from the query string.
 */
function ppo_doc_archive_state($doc_type)
{
    $config = ppo_doc_archive_config($doc_type);

    $sort = isset($_GET['sort']) ? sanitize_key(wp_unslash($_GET['sort'])) : '';
    if (!in_array($sort, $config['sort'], true)) {
        $sort = $config['default'];
    }

    $dir = (isset($_GET['dir']) && strtolower(wp_unslash($_GET['dir'])) === 'asc') ? 'asc' : 'desc';

    $filters = array();
    foreach (array_keys($config['filters']) as $filter) {
        $param = 'f-' . $filter;
        if (!isset($_GET[$param])) {
            continue;
        }
        $raw = wp_unslash($_GET[$param]);

        if ($filter === 'case-type') {
            $ids = array_values(array_unique(array_filter(array_map('absint', (array)$raw))));
            if ($ids) {
                $filters[$filter] = $ids;
            }
        } elseif (is_string($raw)) {
            $raw = sanitize_text_field($raw);
            if ($raw !== '' && $raw !== '-1') {
                $filters[$filter] = $raw;
            }
        }
    }

    return array(
        'sort' => $sort,
        'dir' => $dir,
        'default_sort' => $config['default'],
        'filters' => $filters,
    );
}

/**
 * Convert the archive state into the query string params that represent it.
 */
function ppo_doc_archive_state_to_params($state)
{
    $params = array();
    if ($state['sort'] !== $state['default_sort'] || $state['dir'] !== 'desc') {
        $params['sort'] = $state['sort'];
        $params['dir'] = $state['dir'];
    }
    foreach ($state['filters'] as $filter => $value) {
        $params['f-' . $filter] = $value;
    }
    return $params;
}

/**
 * Archive URL (always page 1) for the current state with $changes applied.
 *
 * $changes: 'sort' / 'dir' to change sorting, 'filters' => [filter => value]
 * to set a filter, where a null value removes it.
 */
function ppo_doc_archive_url($state, $changes = array())
{
    if (isset($changes['sort'])) {
        $state['sort'] = $changes['sort'];
    }
    if (isset($changes['dir'])) {
        $state['dir'] = $changes['dir'];
    }
    if (isset($changes['filters'])) {
        foreach ($changes['filters'] as $filter => $value) {
            if ($value === null || $value === array()) {
                unset($state['filters'][$filter]);
            } else {
                $state['filters'][$filter] = $value;
            }
        }
    }

    $base = get_term_link(get_queried_object());
    if (is_wp_error($base)) {
        return '';
    }

    $params = ppo_doc_archive_state_to_params($state);
    return $params ? $base . '?' . http_build_query($params) : $base;
}

/**
 * Hidden inputs carrying the current state, for the GET forms in the filter
 * bar. $exclude is the filter the form itself sets.
 */
function ppo_doc_archive_hidden_inputs($state, $exclude)
{
    unset($state['filters'][$exclude]);
    $params = ppo_doc_archive_state_to_params($state);

    $html = '';
    foreach ($params as $name => $value) {
        foreach ((array)$value as $v) {
            $field = is_array($value) ? $name . '[]' : $name;
            $html .= '<input type="hidden" name="' . esc_attr($field) . '" value="' . esc_attr($v) . '">';
        }
    }
    return $html;
}

/**
 * Apply sorting, filtering and page size to the document type archive.
 */
function ppo_doc_archive_pre_get_posts($query)
{
    if (is_admin() || !$query->is_main_query() || !$query->is_tax('document_type')) {
        return;
    }

    $term = get_term_by('slug', $query->get('document_type'), 'document_type');
    $doc_type = $term ? $term->slug : '';
    $state = ppo_doc_archive_state($doc_type);

    $query->set('posts_per_page', PPO_DOC_ARCHIVE_PER_PAGE);
    $query->set('post_status', 'publish');
    $query->set('meta_key', ppo_doc_archive_sort_meta_key($state['sort']));
    $query->set('orderby', 'meta_value');
    $query->set('order', strtoupper($state['dir']));
    // Dates are stored as d/m/Y, so they need converting to sort correctly
    $query->set('ppo_order_by_date_meta', true);

    $meta_query = array('relation' => 'AND');
    $no_results = false;

    foreach ($state['filters'] as $filter => $value) {
        switch ($filter) {
            case 'document-date':
                // Year filter: matches the "/YYYY" part of d/m/Y
                $meta_query[] = array(
                    'key' => 'document-date',
                    'value' => '/' . substr($value, 0, 4),
                    'compare' => 'LIKE'
                );
                break;

            case 'case-type':
                // Stored as a serialised array of term IDs; must have every selected type
                foreach ($value as $case_type_id) {
                    $meta_query[] = array(
                        'key' => 'case-type',
                        'value' => '"' . $case_type_id . '"',
                        'compare' => 'LIKE'
                    );
                }
                break;

            case 'establishment-type':
                // Establishment type is a taxonomy on establishments, so find
                // the matching establishments and filter documents by them
                $establishment_ids = get_posts(array(
                    'post_type' => 'establishment',
                    'posts_per_page' => -1,
                    'fields' => 'ids',
                    'tax_query' => array(
                        array(
                            'taxonomy' => 'establishment-type',
                            'terms' => absint($value),
                            'include_children' => false
                        )
                    )
                ));
                if (!$establishment_ids) {
                    $no_results = true;
                    break;
                }
                $meta_query[] = array(
                    'key' => 'fii-establishment',
                    'value' => $establishment_ids,
                    'compare' => 'IN'
                );
                break;

            case 'establishment':
                $establishment_ids = get_posts(array(
                    'post_type' => 'establishment',
                    'title' => $value,
                    'posts_per_page' => 1,
                    'fields' => 'ids'
                ));
                if (!$establishment_ids) {
                    $no_results = true;
                    break;
                }
                $meta_query[] = array(
                    'key' => 'fii-establishment',
                    'value' => $establishment_ids[0]
                );
                break;

            default:
                // fii-death-type, fii-gender, fii-age: exact meta match
                $meta_query[] = array(
                    'key' => $filter,
                    'value' => $value
                );
        }
    }

    if (count($meta_query) > 1) {
        $query->set('meta_query', $meta_query);
    }
    if ($no_results) {
        $query->set('post__in', array(0));
    }
}

add_action('pre_get_posts', 'ppo_doc_archive_pre_get_posts');

/**
 * Order d/m/Y date meta values as dates for queries flagged above.
 */
function ppo_doc_archive_posts_orderby($orderby, $query)
{
    if ($query->get('ppo_order_by_date_meta')) {
        $orderby = wdw_query_orderby_postmeta_date($orderby);
    }
    return $orderby;
}

add_filter('posts_orderby', 'ppo_doc_archive_posts_orderby', 10, 2);

/**
 * Bootstrap-styled pagination for the main query.
 */
function ppo_doc_archive_pagination()
{
    global $wp_query;

    $links = paginate_links(array(
        'total' => $wp_query->max_num_pages,
        'current' => max(1, get_query_var('paged')),
        'mid_size' => 2,
        'prev_text' => '&laquo; Previous',
        'next_text' => 'Next &raquo;',
        'type' => 'array'
    ));

    if (!$links) {
        return '';
    }

    $html = '<nav class="document-pagination" aria-label="Results pages"><ul class="pagination">';
    foreach ($links as $link) {
        $classes = array();
        if (strpos($link, 'current') !== false) {
            $classes[] = 'active';
        }
        if (strpos($link, 'dots') !== false) {
            $classes[] = 'disabled';
        }
        $html .= '<li' . ($classes ? ' class="' . implode(' ', $classes) . '"' : '') . '>' . $link . '</li>';
    }
    $html .= '</ul></nav>';

    return $html;
}
