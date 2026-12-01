<?php

use ErnestDefoe\OpenSearch\Api\Controller\RebuildController;
use ErnestDefoe\OpenSearch\Api\Controller\TestConnectionController;
use ErnestDefoe\OpenSearch\Api\ForumAttributes;
use ErnestDefoe\OpenSearch\Console\IndexCommand;
use ErnestDefoe\OpenSearch\Provider\SearchProvider;
use ErnestDefoe\OpenSearch\Search\Discussion\DiscussionIndexer;
use ErnestDefoe\OpenSearch\Search\Discussion\FulltextFilter as DiscussionFulltextFilter;
use ErnestDefoe\OpenSearch\Search\Discussion\OpenSearchDiscussionSearcher;
use ErnestDefoe\OpenSearch\Search\Discussion\PostReindexer;
use ErnestDefoe\OpenSearch\Search\OpenSearchDriver;
use ErnestDefoe\OpenSearch\Search\Post\FulltextFilter as PostFulltextFilter;
use ErnestDefoe\OpenSearch\Search\Post\OpenSearchPostSearcher;
use ErnestDefoe\OpenSearch\Search\Post\PostIndexer;
use ErnestDefoe\OpenSearch\Search\User\FulltextFilter as UserFulltextFilter;
use ErnestDefoe\OpenSearch\Search\User\OpenSearchUserSearcher;
use ErnestDefoe\OpenSearch\Search\User\UserIndexer;
use Flarum\Api\Resource\ForumResource;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\User\User;

return [
    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(ForumAttributes::class),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\SearchDriver(OpenSearchDriver::class))
        ->addSearcher(Discussion::class, OpenSearchDiscussionSearcher::class)
        ->setFulltext(OpenSearchDiscussionSearcher::class, DiscussionFulltextFilter::class)
        ->addSearcher(User::class, OpenSearchUserSearcher::class)
        ->setFulltext(OpenSearchUserSearcher::class, UserFulltextFilter::class)
        ->addSearcher(Post::class, OpenSearchPostSearcher::class)
        ->setFulltext(OpenSearchPostSearcher::class, PostFulltextFilter::class),

    (new Extend\SearchIndex())
        ->indexer(Discussion::class, DiscussionIndexer::class)
        // Both post indexers are registered: PostReindexer refreshes the parent
        // discussion's document, PostIndexer maintains the separate posts index.
        // 🚨 Under CommentPost as well as Post: core observes the exact class
        // it is given, and a reply is saved as a CommentPost, whose model
        // events (and its `hidden` event, declared only on CommentPost) a Post
        // observer never hears. Under Post alone, no new reply, edit, hide or
        // delete ever reached the index until the next full rebuild.
        ->indexer(Post::class, PostReindexer::class)
        ->indexer(Post::class, PostIndexer::class)
        ->indexer(CommentPost::class, PostReindexer::class)
        ->indexer(CommentPost::class, PostIndexer::class)
        ->indexer(User::class, UserIndexer::class),

    // 🚨 Through ->register(): a constructor argument is silently ignored,
    // and the provider (filter mirroring, the connection singleton) never ran.
    (new Extend\ServiceProvider())
        ->register(SearchProvider::class),

    (new Extend\Console())
        ->command(IndexCommand::class),

    (new Extend\Routes('api'))
        ->get('/opensearch/status', 'ernestdefoe-opensearch.status', TestConnectionController::class)
        ->post('/opensearch/rebuild', 'ernestdefoe-opensearch.rebuild', RebuildController::class),
];
