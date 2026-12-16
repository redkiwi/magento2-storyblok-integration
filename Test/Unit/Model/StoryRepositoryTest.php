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
    private PrefixSlug&MockObject $prefixSlug;
    private LoggerInterface&MockObject $logger;
    private StoryRepository $repository;

    protected function setUp(): void
    {
        $this->client = $this->createMock(Client::class);
        $clientFactory = $this->createMock(ClientFactory::class);
        $clientFactory->method('create')->willReturn($this->client);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->prefixSlug = $this->createMock(PrefixSlug::class);
        $this->prefixSlug->method('__invoke')->willReturnCallback(static fn (string $slug): string => "en/{$slug}");
        $this->logger = $this->createMock(LoggerInterface::class);
        $spaceHash = $this->createMock(SpaceHashProvider::class);
        $spaceHash->method('getHash')->willReturn('space');

        $this->repository = new StoryRepository(
            $clientFactory,
            $this->cache,
            new Json(),
            $this->prefixSlug,
            $this->createMock(LinkRepository::class),
            $this->createMock(Config::class),
            $this->logger,
            $spaceHash
        );
    }

    public function testMissingStoryIsCachedAsNotFound(): void
    {
        $this->client->method('getStoryBySlug')->willThrowException(new ApiException('Not found', 404));

        $this->cache->expects($this->once())->method('save')
            ->with('[]', $this->anything(), ['storyblok_slug_en/about', 'storyblok']);

        $this->assertSame([], $this->repository->getStoryBySlug('about'));
    }

    public function testFullSlugCarriesTheStorePrefix(): void
    {
        $this->assertSame('en/about', $this->repository->fullSlug('about'));
    }

    public function testStoryIsCachedWithTheTagAMergedReleasePurges(): void
    {
        $response = $this->createMock(Client::class);
        $response->method('getBody')->willReturn(['story' => ['id' => 12]]);
        $this->client->method('getStoryBySlug')->with('en/about')->willReturn($response);

        $this->cache->expects($this->once())->method('save')
            ->with($this->anything(), $this->anything(), ['storyblok_12', 'storyblok']);

        $this->assertSame(['id' => 12], $this->repository->getStoryBySlug('about'));
    }

    public function testApiTokenIsNotLogged(): void
    {
        $this->client->method('getStoryBySlug')->willThrowException(
            new ApiException('`GET https://api.storyblok.com/v2/cdn/stories/en/about?token=s3cret` resulted in 404', 404)
        );

        $this->logger->expects($this->once())->method('info')->with(
            $this->logicalNot($this->stringContains('s3cret')),
            ['code' => 404]
        );

        $this->repository->getStoryBySlug('about');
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
