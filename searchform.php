<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
    <input type="search" name="s" placeholder="搜索文章" aria-label="搜索文章" required value="<?php echo get_search_query(); ?>">
    <button>搜索</button>
</form>
