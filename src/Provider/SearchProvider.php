<?php

namespace ErnestDefoe\OpenSearch\Provider;

use ErnestDefoe\OpenSearch\OpenSearchConnection;
use ErnestDefoe\OpenSearch\Search\Discussion\OpenSearchDiscussionSearcher;
use ErnestDefoe\OpenSearch\Search\Post\OpenSearchPostSearcher;
use ErnestDefoe\OpenSearch\Search\User\OpenSearchUserSearcher;
use Flarum\Discussion\Search\DiscussionSearcher;
use Flarum\Foundation\AbstractServiceProvider;
use Flarum\Post\Filter\PostSearcher;
use Flarum\User\Search\UserSearcher;

/**
 * Each searcher here is a distinct class, so it owns its own fulltext mapping
 * without clobbering the database driver's. The cost of that is that filters
 * and mutators registered against core's searchers — by core itself, and by
 * extensions such as flarum/tags for `tag:` refinement — are keyed to the core
 * class and would never reach these. Mirroring them across at resolution time
 * means an OpenSearch fulltext search honours exactly the same refinements as
 * a database one.
 *
 * This affects result *refinement* only. Permissions never depend on it: every
 * searcher's getQuery() applies whereVisibleTo regardless of what is mirrored.
 *
 * Core has no public extender for "copy another searcher's filters", so this
 * extends the same two bindings core's own Extend\SearchDriver extends
 * ('flarum.search.filters' / 'flarum.search.mutators', bound in
 * Search\SearchServiceProvider). If core ever renames them, the integration
 * test core_filters_and_mutators_reach_the_opensearch_searchers fails in CI.
 */
class SearchProvider extends AbstractServiceProvider
{
    /**
     * This driver's searcher => the core searcher whose filters/mutators it mirrors.
     */
    protected const MIRROR = [
        OpenSearchDiscussionSearcher::class => DiscussionSearcher::class,
        OpenSearchUserSearcher::class => UserSearcher::class,
        OpenSearchPostSearcher::class => PostSearcher::class,
    ];

    public function register(): void
    {
        $this->container->singleton(OpenSearchConnection::class);

        // The namespace was Ernestdefoe\OpenSearch\ (lower-case d) until this release: an extension that still
        // resolves these by that spelling gets the same shared instance (container keys are case-sensitive).
        foreach ([OpenSearchConnection::class] as $abstract) {
            $this->container->alias($abstract, 'Ernestdefoe'.substr($abstract, 11)); // standards-ok: compat spelling
        }
    }

    /**
     * In boot(), not register(): extensions that load after this one add their
     * filters later, and a mirror taken at register time missed them.
     */
    public function boot(): void
    {
        $this->container->extend('flarum.search.filters', function (array $filters) {
            foreach (self::MIRROR as $mine => $parent) {
                $filters[$mine] = array_values(array_unique(array_merge(
                    $filters[$mine] ?? [],
                    $filters[$parent] ?? []
                )));
            }

            return $filters;
        });

        $this->container->extend('flarum.search.mutators', function (array $mutators) {
            foreach (self::MIRROR as $mine => $parent) {
                $mutators[$mine] = array_merge(
                    $mutators[$mine] ?? [],
                    $mutators[$parent] ?? []
                );
            }

            return $mutators;
        });
    }
}
