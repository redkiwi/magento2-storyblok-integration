<?php

declare(strict_types=1);

namespace MediaLounge\Storyblok\Test\Unit\Model\Cache;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\CacheContextFactory;
use MediaLounge\Storyblok\Model\Cache\StoryCachePurger;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class StoryCachePurgerTest extends TestCase
{
    private CacheInterface&MockObject $cache;
    private ManagerInterface&MockObject $eventManager;
    private StoryCachePurger $purger;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
        $this->eventManager = $this->createMock(ManagerInterface::class);
        $cacheContextFactory = $this->createMock(CacheContextFactory::class);
        $cacheContextFactory->method('create')->willReturnCallback(fn () => new CacheContext());

        $this->purger = new StoryCachePurger($this->cache, $cacheContextFactory, $this->eventManager);
    }

    public function testPurgeCleansStoryTagsAndDispatchesTagPurge(): void
    {
        $expected = ['storyblok_12', 'storyblok_slug_en/about'];

        $this->cache->expects($this->once())->method('clean')->with($expected);
        $this->eventManager->expects($this->once())
            ->method('dispatch')
            ->with('clean_cache_by_tags', $this->callback(
                fn (array $data): bool => $data['object']->getIdentities() === $expected
            ));

        $this->purger->purge([12, 12], ['en/about']);
    }

    public function testPurgeWithoutStoriesDoesNothing(): void
    {
        $this->cache->expects($this->never())->method('clean');
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->purger->purge([], []);
    }

    public function testPurgeAllUsesTheBareTagOnly(): void
    {
        $this->cache->expects($this->once())->method('clean')->with(['storyblok']);
        $this->eventManager->expects($this->once())
            ->method('dispatch')
            ->with('clean_cache_by_tags', $this->callback(
                fn (array $data): bool => $data['object']->getIdentities() === ['storyblok']
            ));

        $this->purger->purgeAll();
    }
}
