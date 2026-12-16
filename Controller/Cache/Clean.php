<?php

namespace MediaLounge\Storyblok\Controller\Cache;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use MediaLounge\Storyblok\Model\Cache\StoryCachePurger;
use MediaLounge\Storyblok\Model\Config;

class Clean extends Action implements HttpPostActionInterface
{
    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var Json
     */
    private $json;

    /**
     * @var StoryCachePurger
     */
    private $storyCachePurger;

    /**
     * @var Config
     */
    private $config;

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        Json $json,
        StoryCachePurger $storyCachePurger,
        Config $config
    ) {
        parent::__construct($context);

        $this->resultJsonFactory = $resultJsonFactory;
        $this->json = $json;
        $this->storyCachePurger = $storyCachePurger;
        $this->config = $config;
    }

    public function execute(): ResultInterface
    {
        $success = false;
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $postContent = $this->json->unserialize($request->getContent());

        if (!$this->config->isWebhookSignatureValidationEnabled() || $this->isSignatureValid($request)) {
            if (isset($postContent['story_id'])) {
                // The webhook names the story's full slug in the brackets that end the line, after a title that may
                // hold brackets too: "… published the Story Title (full/slug)", then the story's URL on the next line
                preg_match('/\(([^()]*)\)\s*$/m', (string) ($postContent['text'] ?? ''), $slug);

                $this->storyCachePurger->purge(
                    [$postContent['story_id']],
                    isset($slug[1]) && $slug[1] !== '' ? [$slug[1]] : []
                );
                $success = true;
            } elseif (
                isset($postContent['action']) &&
                $postContent['action'] === 'release_merged'
            ) {
                $this->storyCachePurger->purgeAll();
                $success = true;
            }
        }

        $result = $this->resultJsonFactory->create();
        $result->setData(['success' => $success]);

        return $result;
    }

    /**
     * Verify that the request is actually coming from Storyblok
     */
    private function isSignatureValid(HttpRequest $request): bool
    {
        $secret = $this->config->webhookSecret();
        // With no secret configured the HMAC key is public, so anyone could sign a request.
        if ($secret === '') {
            return false;
        }

        $signature = hash_hmac('sha1', $request->getContent(), $secret);
        // An unsigned request has no header: getHeader() answers false, which must be a refusal, not a 500.
        $header = $request->getHeader('Webhook-Signature');
        if (!is_string($header)) {
            return false;
        }

        return hash_equals($signature, $header);
    }
}
