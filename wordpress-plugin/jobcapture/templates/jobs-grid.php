<?php
/**
 * The jobs grid — rendered by [jobcapture] and the jobcapture/jobs block. Runs in
 * {@see \JobCapture\Plugin\Render::render()}'s scope, where $query is the WP_Query of published jc_job posts.
 *
 * @package JobCapture\Plugin
 *
 * @var \WP_Query $query
 */

if (! defined('ABSPATH')) {
    exit;
}

if (! $query->have_posts()) {
    echo '<p class="jobcapture-empty">' . esc_html__('No recent jobs to show yet.', 'jobcapture') . '</p>';

    return;
}

static $printed_styles = false;
if (! $printed_styles) {
    $printed_styles = true;
    echo '<style>
        .jobcapture-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:20px;margin:1.5rem 0}
        .jc-job-card{border:1px solid rgba(0,0,0,.08);border-radius:12px;overflow:hidden;background:#fff;display:flex;flex-direction:column}
        .jc-job-thumb{display:block;aspect-ratio:4/3;background:#f1f5f9;overflow:hidden}
        .jc-job-thumb img{width:100%;height:100%;object-fit:cover}
        .jc-job-body{padding:14px 16px;display:flex;flex-direction:column;gap:6px}
        .jc-job-title{margin:0;font-size:1.05rem;line-height:1.3}
        .jc-job-title a{text-decoration:none;color:inherit}
        .jc-job-city{margin:0;font-size:.8rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7}
        .jc-job-excerpt{margin:0;font-size:.92rem;opacity:.85}
    </style>';
}
?>
<div class="jobcapture-grid">
    <?php
    while ($query->have_posts()) :
        $query->the_post();
        ?>
        <article class="jc-job-card">
            <a href="<?php the_permalink(); ?>" class="jc-job-thumb">
                <?php if (has_post_thumbnail()) {
                    the_post_thumbnail('medium_large');
                } ?>
            </a>
            <div class="jc-job-body">
                <h3 class="jc-job-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                <?php $cities = get_the_term_list(get_the_ID(), \JobCapture\Plugin\Cpt::TAX_CITY, '', ', '); ?>
                <?php if ($cities && ! is_wp_error($cities)) : ?>
                    <p class="jc-job-city"><?php echo wp_kses_post($cities); ?></p>
                <?php endif; ?>
                <?php $excerpt = get_the_excerpt(); ?>
                <?php if ($excerpt !== '') : ?>
                    <p class="jc-job-excerpt"><?php echo esc_html(wp_trim_words($excerpt, 24)); ?></p>
                <?php endif; ?>
            </div>
        </article>
    <?php endwhile; ?>
</div>
