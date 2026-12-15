<?php

namespace MediaLounge\Storyblok\Model\ItemProvider;

/**
 * Which stories the sitemap leaves out. A class of its own so a plugin can add rules: the provider calling its
 * own method would bypass the interceptor.
 */
class StoryExclusion
{
    /**
     * @param array<string, mixed> $story
     */
    public function isExcluded(array $story): bool
    {
        $content = $story['content'] ?? [];

        return !empty($content['no_index']) || !empty($content['no_follow']);
    }
}
