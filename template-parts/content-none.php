<?php if ( is_search() ) : ?>
    <div class="empty-search">
        <?php echo prism_icon( 'inbox', 52, false, 'glass' ); ?>
        <h2>没有找到相关内容</h2>
        <p>试试更短的关键词，或<a href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a>。</p>
    </div>
<?php else : ?>
    <p>没有找到文章。<a href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a></p>
<?php endif; ?>
