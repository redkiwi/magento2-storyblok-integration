<?php

namespace MediaLounge\Storyblok\Model\ItemProvider;

use Magento\Sitemap\Model\SitemapItemInterfaceFactory;
use Magento\Sitemap\Model\ItemProvider\ConfigReaderInterface;
use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Store\Model\StoreManagerInterface;
use MediaLounge\Storyblok\Model\{ClientFactory, Config};

class Story implements ItemProviderInterface
{
    const STORIES_PER_PAGE = 100;

    /**
     * @param string[] $components Story content types listed in the sitemap (di.xml `components`)
     */
    public function __construct(
        private readonly ConfigReaderInterface $configReader,
        private readonly SitemapItemInterfaceFactory $itemFactory,
        private readonly ClientFactory $clientFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly StoryExclusion $storyExclusion,
        private readonly array $components = ['page']
    ) {}

    public function getItems($storeId)
    {
        $stories = [];
        $page = 1;
        // A client per call: the sitemap cron generates every store in one process, under that store's emulation.
        $client = $this->clientFactory->create();

        do {
            $response = $this->getStories($client, $page);
            $stories = array_merge($stories, $response->getBody()['stories']);
            // Storyblok sends the header lowercase (`total`).
            $headers = array_change_key_case((array) $response->getHeaders(), CASE_LOWER);
            $totalPages = isset($headers['total'][0])
                ? ceil($headers['total'][0] / self::STORIES_PER_PAGE)
                : 1;
        } while (++$page <= $totalPages);

        $language = $this->config->language();
        $slugPrefix = $this->config->slugPrefix();

        // Exclude pages from other language directories
        if ($slugPrefix) {
            $stories = array_filter(
                $stories,
                function ($item) use ($slugPrefix) {
                    return !preg_match('#^/?[a-z]{2}/#i', $item['full_slug'])
                        || str_starts_with($item['full_slug'], $slugPrefix . '/');
                }
            );
        }

        $stories = array_filter($stories, fn (array $item): bool => !$this->storyExclusion->isExcluded($item));

        $items = array_map(
            function ($item) use ($storeId, $language, $slugPrefix) {
                $link = $item['full_slug'];
                if (!$slugPrefix && $language && str_starts_with($link, $language)) {
                    $link = substr($link, strlen($language) + 1);
                } elseif ($slugPrefix && str_starts_with($link, $slugPrefix)) {
                    $link = substr($link, strlen($slugPrefix) + 1);
                }

                return $this->itemFactory->create([
                    'url' => $link,
                    'updatedAt' => $item['published_at'],
                    'priority' => $this->configReader->getPriority($storeId),
                    'changeFrequency' => $this->configReader->getChangeFrequency($storeId),
                    'custom_label' => $item['custom_label'] ?? null,
                ]);
            },
            $stories
        );

        return $items;
    }

    private function getStories(\Storyblok\Client $client, int $page = 1): \Storyblok\Client
    {
        $response = $client->getStories([
            'page' => $page,
            'per_page' => self::STORIES_PER_PAGE,
            'filter_query[component][in]' => implode(',', $this->components)
        ]);

        return $response;
    }
}
