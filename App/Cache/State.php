<?php
namespace MediaLounge\Storyblok\App\Cache;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\DeploymentConfig\Writer;

class State extends \Magento\Framework\App\Cache\State
{
    /**
     * @var RequestInterface
     */
    private $request;

    public function __construct(
        RequestInterface $request,
        DeploymentConfig $config,
        Writer $writer,
        $banAll = false
    ) {
        parent::__construct($config, $writer, $banAll);

        $this->request = $request;
    }

    public function isEnabled($cacheType): bool
    {
        // Not the JSON body's `_storyblok`: any visitor could post one to any page. The live-preview render
        // opts out of the block cache itself (Container::getCacheLifetime()), and a POST never comes from the FPC.
        if (in_array($cacheType, ['block_html', 'full_page']) && $this->request->getParam('_storyblok')) {
            return false;
        }

        return parent::isEnabled($cacheType);
    }
}
