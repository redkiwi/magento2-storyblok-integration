<?php

declare(strict_types=1);

namespace MediaLounge\Storyblok\Test\Unit\Block;

use Magento\Framework\App\State;
use Magento\Framework\View\Element\Template\Context;
use Magento\Framework\View\FileSystem;
use MediaLounge\Storyblok\Block\Container;
use MediaLounge\Storyblok\Model\SpaceHashProvider;
use MediaLounge\Storyblok\Model\StoryRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ContainerIdentitiesTest extends TestCase
{
    public function testSlugTagIsTheFullSlugTheWebhookPurges(): void
    {
        $this->assertSame(
            ['storyblok_slug_nl/home', 'storyblok'],
            $this->container(['slug' => 'home'])->getIdentities()
        );
    }

    public function testStoryIsTaggedByItsId(): void
    {
        $this->assertSame(
            ['storyblok_12', 'storyblok'],
            $this->container(['story' => ['id' => 12]])->getIdentities()
        );
    }

    public function testContainerWithoutStoryHasNoTags(): void
    {
        $this->assertSame([], $this->container([])->getIdentities());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function container(array $data): Container
    {
        $storyRepository = $this->createMock(StoryRepository::class);
        $storyRepository->method('fullSlug')->willReturnCallback(static fn (string $slug): string => "nl/{$slug}");

        return new Container(
            $this->createMock(FileSystem::class),
            $storyRepository,
            $this->createMock(LoggerInterface::class),
            $this->createMock(State::class),
            $this->createMock(SpaceHashProvider::class),
            $this->createMock(Context::class),
            $data
        );
    }
}
