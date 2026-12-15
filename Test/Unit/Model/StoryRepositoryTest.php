<?php

declare(strict_types=1);

namespace MediaLounge\Storyblok\Test\Unit\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use MediaLounge\Storyblok\Model\ClientFactory;
use MediaLounge\Storyblok\Model\Config;
use MediaLounge\Storyblok\Model\LinkRepository;
use MediaLounge\Storyblok\Model\PrefixSlug;
use MediaLounge\Storyblok\Model\SpaceHashProvider;
use MediaLounge\Storyblok\Model\StoryRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Storyblok\ApiException;
use Storyblok\Client;

class StoryRepositoryTest extends TestCase
{
    private Client&MockObject $client;
    private CacheInterface&MockObject $cache;
    private StoryRepository $repository;

    protected function setUp(): void
    {
        $this->client = $this->createMock(Client::class);
        $clientFactory = $this->createMock(ClientFactory::class);
        $clientFactory->method('create')->willReturn($this->client);
        $this->cache = $this->createMock(CacheInterface::class);
        $prefixSlug = $this->createMock(PrefixSlug::class);
        $prefixSlug->method('__invoke')->willReturnArgument(0);
        $spaceHash = $this->createMock(SpaceHashProvider::class);
        $spaceHash->method('getHash')->willReturn('space');

        $this->repository = new StoryRepository(
            $clientFactory,
            $this->cache,
            new Json(),
            $prefixSlug,
            $this->createMock(LinkRepository::class),
            $this->createMock(Config::class),
            $this->createMock(LoggerInterface::class),
            $spaceHash
        );
    }

    public function testMissingStoryIsCachedAsNotFound(): void
    {
        $this->client->method('getStoryBySlug')->willThrowException(new ApiException('Not found', 404));

        $this->cache->expects($this->once())->method('save')->with('[]', $this->anything(), ['storyblok_slug_about']);

        $this->assertSame([], $this->repository->getStoryBySlug('about'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function failureCodes(): array
    {
        return ['transport error' => [0], 'rate limit' => [429], 'unauthorised' => [401]];
    }

    #[DataProvider('failureCodes')]
    public function testFailedLookupIsNotCached(int $code): void
    {
        $this->client->method('getStoryBySlug')->willThrowException(new ApiException('Failed', $code));

        $this->cache->expects($this->never())->method('save');

        $this->assertSame([], $this->repository->getStoryBySlug('about'));
    }
}
