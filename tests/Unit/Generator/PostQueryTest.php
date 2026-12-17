<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Generator\PostQuery;

it('lists posts newest first, as a feed', function (): void {
    Functions\when('is_post_type_hierarchical')->justReturn(false);
    Functions\expect('get_posts')->once()->withArgs(static fn (array $args): bool => $args['post_type'] === 'post'
        && $args['post_status'] === 'publish'
        && $args['posts_per_page'] === 25
        && $args['fields'] === 'ids'
        && $args['has_password'] === false
        && $args['orderby'] === 'date'
        && $args['order'] === 'DESC'
        && $args['no_found_rows'] === true
        && $args['ignore_sticky_posts'] === true
        && $args['update_post_meta_cache'] === true
        && $args['update_post_term_cache'] === false)->andReturn([3, 2, 1]);

    expect(PostQuery::published('post', 25))->toBe([3, 2, 1]);
});

it('lists pages as a hierarchy, by menu order and title', function (): void {
    Functions\when('is_post_type_hierarchical')->justReturn(true);
    Functions\expect('get_posts')->once()->withArgs(static fn (array $args): bool => $args['orderby'] === 'menu_order title'
        && $args['order'] === 'ASC')->andReturn([1]);

    expect(PostQuery::published('page', 10))->toBe([1]);
});

it('accepts what a filtered query or an object cache may hand back, and ignores the rest', function (): void {
    Functions\when('is_post_type_hierarchical')->justReturn(false);
    Functions\when('get_posts')->justReturn([
        4,
        '5',
        new WP_Post(['ID' => 6]),
        '7a',
        '',
        null,
        4.5,
        ['x'],
    ]);

    expect(PostQuery::published('post', 50))->toBe([4, 5, 6]);
});
