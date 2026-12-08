<?php
/*
 * Document type archive.
 *
 * Results are queried, sorted, filtered and paginated server side - see
 * lib/document-archive.php. Sort and filter controls are plain links/forms
 * that reload the page with query string parameters.
 */

global $wp_query, $wpdb, $ppo_meta_boxes;

$doc_type = ppo_doc_archive_doc_type();
$filter_object = ppo_doc_archive_config($doc_type);
$current_filters = $filter_object['filters'];
$current_sorts = $filter_object['sort'];
$state = ppo_doc_archive_state($doc_type);
?>

<nav id="sort-filter">
    <div class="report-container">
        <?php
        // Output sort controls
        echo "<div class='sorts'><div class='group-label'>Sort</div>";
        foreach ($current_sorts as $sort) {
            $sort_text = str_replace("-", " ", ucfirst($sort));
            $sort_text = str_replace("Website date", "Publish date", $sort_text); //rename title to venacular

            if ($sort === $state['sort']) {
                // Active sort: show current direction, link toggles it
                $sort_class = $state['dir'];
                $next_dir = ($state['dir'] === 'desc') ? 'asc' : 'desc';
            } else {
                $sort_class = 'off';
                $next_dir = 'desc';
            }
            $sort_url = ppo_doc_archive_url($state, array('sort' => $sort, 'dir' => $next_dir));

            echo "<a class='sort-control " . esc_attr($sort_class) . "' href='" . esc_url($sort_url) . "'>" . esc_html($sort_text) . "</a>";
        }
        echo "</div>";

        // Output filter controls
        echo "<div class='filters'><div class='group-label'>Filter</div>";
        echo '<div class="filter-controls">';
        foreach ($current_filters as $filter => $values) {
            $active_value = isset($state['filters'][$filter]) ? $state['filters'][$filter] : null;

            // Build the list of options for this filter
            $orig_values = $values;
            $values = array();
            switch ($orig_values) {
                case "all":
                    $terms = get_terms($filter, array('hide_empty' => 0, 'orderby' => 'thets_order'));
                    if (!is_wp_error($terms)) {
                        foreach ($terms as $term) {
                            $values[] = array("label" => $term->name, "option" => (string)$term->term_id);
                        }
                    } else {
                        $outputArray = array('choices' => array());
                        $arrIt = new RecursiveIteratorIterator(new RecursiveArrayIterator($ppo_meta_boxes));
                        foreach ($arrIt as $sub) {
                            $subArray = $arrIt->getSubIterator();
                            if (isset($subArray['id']) && $subArray['id'] === $filter) {
                                $outputArray = iterator_to_array($subArray);
                            }
                        }
                        foreach ($outputArray['choices'] as $choice) {
                            $values[] = array("label" => $choice['label'], "option" => (string)$choice['value']);
                        }
                    }
                    break;
                case "years":
                    for ($y = 2000; $y <= date("Y"); $y++) {
                        $values[] = array("label" => "$y", "option" => "$y");
                    }
                    break;
                case "autocomplete":
                    $values = $wpdb->get_col($wpdb->prepare(
                        "SELECT post_title FROM $wpdb->posts WHERE post_type = %s AND post_status = 'publish' ORDER BY post_title ASC",
                        $filter
                    ));
                    break;
            }

            // Label shown next to the filter name
            $current_label = 'All';
            if ($orig_values === 'autocomplete') {
                if ($active_value !== null) {
                    $current_label = $active_value;
                }
            } elseif ($active_value !== null) {
                $active_labels = array();
                foreach ($values as $option) {
                    if (in_array($option['option'], array_map('strval', (array)$active_value), true)) {
                        $active_labels[] = $option['label'];
                    }
                }
                if ($active_labels) {
                    $current_label = implode(', ', $active_labels);
                }
            }
            ?>
            <div class="filter-control">
                <div class='filter-header'>
                    <?php echo ucfirst(str_replace(array("-", "fii ", "establishment type", "death type"),
                        array(" ", "", "location", "cause"), $filter)); ?>
                    <div class='filter-current'><?php echo esc_html($current_label); ?></div>
                </div>
                <div class='filter-options'>
                <?php if ($orig_values === 'autocomplete'): ?>
                    <form class="filter-form" method="get" action="<?php echo esc_url(get_term_link(get_queried_object())); ?>">
                        <?php echo ppo_doc_archive_hidden_inputs($state, $filter); ?>
                        <input id="<?php echo esc_attr($filter); ?>-ac" name="f-<?php echo esc_attr($filter); ?>"
                               value="<?php echo esc_attr($active_value); ?>" aria-label="<?php echo esc_attr(ucfirst($filter)); ?>">
                        <?php if ($active_value !== null): ?>
                            <a class="ac-reset" href="<?php echo esc_url(ppo_doc_archive_url($state, array('filters' => array($filter => null)))); ?>">Reset</a>
                        <?php endif; ?>
                    </form>
                    <script>
                        $(function () {
                            var availableValues = <?php echo wp_json_encode($values); ?>;
                            var $input = $("#<?php echo esc_js($filter); ?>-ac");
                            $input.autocomplete({
                                source: availableValues,
                                minLength: 2,
                                select: function (event, ui) {
                                    $input.val(ui.item.value);
                                    $input.closest('form').submit();
                                }
                            });
                        });
                    </script>
                <?php elseif ($filter === 'case-type'): ?>
                    <form class="filter-form" method="get" action="<?php echo esc_url(get_term_link(get_queried_object())); ?>">
                        <?php echo ppo_doc_archive_hidden_inputs($state, $filter); ?>
                        <?php foreach ($values as $option):
                            $checked = in_array((int)$option['option'], (array)$active_value, true); ?>
                            <input type="checkbox" name="f-case-type[]" id="n-<?php echo esc_attr($option['option']); ?>"
                                   class="filter-option" value="<?php echo esc_attr($option['option']); ?>"<?php checked($checked); ?>>
                            <label for="n-<?php echo esc_attr($option['option']); ?>"><?php echo esc_html($option['label']); ?></label>
                        <?php endforeach; ?>
                        <noscript><button type="submit" class="btn btn-primary">Apply</button></noscript>
                    </form>
                <?php else: ?>
                    <a class="filter-option<?php echo ($active_value === null) ? ' on' : ''; ?>"
                       href="<?php echo esc_url(ppo_doc_archive_url($state, array('filters' => array($filter => null)))); ?>">All</a>
                    <?php foreach ($values as $option): ?>
                        <a class="filter-option<?php echo ($active_value === $option['option']) ? ' on' : ''; ?>"
                           href="<?php echo esc_url(ppo_doc_archive_url($state, array('filters' => array($filter => $option['option'])))); ?>"><?php echo esc_html($option['label']); ?></a>
                    <?php endforeach; ?>
                <?php endif; ?>
                </div>
            </div>
            <?php
        }
        echo '</div>';
        echo "</div>";
        ?>
    </div>
</nav>

<div class="tile-container">

    <div class="page-header">
        <h1><?php echo get_queried_object()->name; ?></h1>
    </div>

    <?php if (term_description()): ?>
        <div class="description-wrapper">
            <div class="document-type-text collapse in" id="hideaway">
                <?php

                $term_desc = str_replace(array("<p>", "</p>"), "", term_description());
                $term_desc_array = explode("\n", $term_desc);
                $col_count = count($term_desc_array);
                $col_width = (100 / ($col_count - 1));

                foreach ($term_desc_array as $td_para) {
                    if (strlen($td_para) != 0) {
                        echo str_replace("\n", "",
                            "<p style='width:$col_width%;padding: 0 1%;display:inline-block;vertical-align:top;'>$td_para</p>");
                    }
                }

                ?>
            </div>
            <button class="btn btn-primary showHide" type="button" data-toggle="collapse" data-target="#hideaway"
                    aria-expanded="false" aria-controls="hideaway">
                Hide details
            </button>
        </div>
    <?php endif; ?>

    <?php if (have_posts()): ?>
        <?php
        $paged = max(1, get_query_var('paged'));
        $first = (($paged - 1) * PPO_DOC_ARCHIVE_PER_PAGE) + 1;
        $last = min($paged * PPO_DOC_ARCHIVE_PER_PAGE, $wp_query->found_posts);
        ?>
        <p class="results-count">
            Showing <?php echo number_format($first); ?>&ndash;<?php echo number_format($last); ?>
            of <?php echo number_format($wp_query->found_posts); ?>
        </p>

        <?php $start_time = microtime(true); ?>
        <div class="tiles">
            <?php while (have_posts()): the_post(); ?>
                <?php 
                // Use transient to cache content tile output for performance improvement
                $content = get_transient( 'content_tile_' . get_the_ID() );
                if ( false === $content ) {
                    // The ob_start() function starts output buffering, capturing all output into a buffer 
                    // instead of sending it to the browser immediately.
                    ob_start();
                    //get_template_part('templates/content-tile', $doc_type); 
                    $content = ob_get_clean();
                    set_transient('content_tile_' . get_the_ID(), $content, MONTH_IN_SECONDS);
                    }
                    echo $content;
                ?>
            <?php endwhile; ?>
        </div>

        <?php echo ppo_doc_archive_pagination(); ?> 
        <?php $end_time = microtime(true); ?>
        <?php $execution_time = $end_time - $start_time; ?>
        <p class="execution-time">Page generated in <?php echo number_format($execution_time, 4); ?> seconds</p>
    <?php else: ?>
        <div class="tiles">
            <br><h2>No results found</h2>
        </div>
    <?php endif; ?>

</div>

<script type="text/javascript">
    $(document).ready(function () {
        // Open/close the filter option menus
        $('.filter-header').on('click', function () {
            var menu = $(this).parent().find('.filter-options');
            if (menu.css('display') == 'none') {
                $('.filters .filter-options').hide();
                menu.show();
                $('.ui-autocomplete-input', menu).focus();
                $(this).parent().parent().find('.filter-control').css('border-bottom', 'none');
                $(this).parent().css('border-bottom', '8px solid #ccc');
            } else {
                menu.hide();
                $(this).parent().css('border-bottom', 'none');
            }
        });
        // Case type checkboxes apply as soon as they change
        $('#sort-filter').on('change', 'input[name="f-case-type[]"]', function () {
            $(this).closest('form').submit();
        });
    });
</script>
