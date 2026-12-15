<?php

declare(strict_types=1);

namespace MediaLounge\Storyblok\Model\Cache;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContextFactory;

/**
 * Purges stories by their cache tags: the cached containers (block cache) and the cached pages, in Varnish or the
 * built-in page cache, that show them.
 *
 * Not `Magento\PageCache\Model\Cache\Type::clean()`: whatever tags it is given, it dispatches
 * `adminhtml_cache_refresh_type`, which bans the whole Varnish cache.
 */
class StoryCachePurger
{
    public const TAG = 'storyblok';
    public const SLUG_TAG = 'storyblok_slug';

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly CacheContextFactory $cacheContextFactory,
        private readonly ManagerInterface $eventManager
    ) {}

    /**
     * @param array<int|string> $storyIds
     * @param string[] $slugs Full slugs, as the container uses them
     */
    public function purge(array $storyIds, array $slugs): void
    {
        $cacheContext = $this->cacheContextFactory->create();
        $cacheContext->registerEntities(self::TAG, array_values(array_unique($storyIds)));
        $cacheContext->registerEntities(self::SLUG_TAG, array_values(array_unique($slugs)));

        $this->clean($cacheContext->getIdentities(), $cacheContext);
    }

    /**
     * Every story at once, by the bare tag each container carries: a merged release does not list its stories.
     */
    public function purgeAll(): void
    {
        $cacheContext = $this->cacheContextFactory->create();
        $cacheContext->registerTags([self::TAG]);

        $this->clean([self::TAG], $cacheContext);
    }

    /**
     * @param string[] $tags
     */
    private function clean(array $tags, \Magento\Framework\Indexer\CacheContext $cacheContext): void
    {
        if ($tags === []) {
            return;
        }

        $this->cache->clean($tags);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $cacheContext]);
    }
}
