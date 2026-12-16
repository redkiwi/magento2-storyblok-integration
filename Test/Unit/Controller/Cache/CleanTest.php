<?php

declare(strict_types=1);

namespace MediaLounge\Storyblok\Test\Unit\Controller\Cache;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use MediaLounge\Storyblok\Controller\Cache\Clean;
use MediaLounge\Storyblok\Model\Cache\StoryCachePurger;
use MediaLounge\Storyblok\Model\Config;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CleanTest extends TestCase
{
    private const SECRET = 'webhook-secret';

    private HttpRequest&MockObject $request;
    private Config&MockObject $config;
    private StoryCachePurger&MockObject $purger;
    private Json&MockObject $result;
    private Clean $controller;

    protected function setUp(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);

        $this->result = $this->createMock(Json::class);
        $resultFactory = $this->createMock(JsonFactory::class);
        $resultFactory->method('create')->willReturn($this->result);

        $this->config = $this->createMock(Config::class);
        $this->config->method('webhookSecret')->willReturn(self::SECRET);
        $this->purger = $this->createMock(StoryCachePurger::class);

        $this->controller = new Clean(
            $context,
            $resultFactory,
            new JsonSerializer(),
            $this->purger,
            $this->config
        );
    }

    public function testPublishPurgesOnlyThePublishedStory(): void
    {
        $this->givenRequest($this->fixture(), true);

        $this->purger->expects($this->once())->method('purge')->with([12345678], ['test']);
        $this->purger->expects($this->never())->method('purgeAll');
        $this->result->expects($this->once())->method('setData')->with(['success' => true]);

        $this->controller->execute();
    }

    public function testSlugIsReadAfterATitleWithBrackets(): void
    {
        $body = str_replace('Story Test (test)', 'Story Sale (NL) (nl/sale)', $this->fixture());
        $this->givenRequest($body, true);

        $this->purger->expects($this->once())->method('purge')->with([12345678], ['nl/sale']);

        $this->controller->execute();
    }

    public function testPublishWithoutSlugPurgesByStoryId(): void
    {
        $this->givenRequest(json_encode(['text' => 'published', 'story_id' => 5]), true);

        $this->purger->expects($this->once())->method('purge')->with([5], []);

        $this->controller->execute();
    }

    public function testMergedReleasePurgesEveryStoryTag(): void
    {
        $this->givenRequest(json_encode(['action' => 'release_merged', 'release_id' => 1]), true);

        $this->purger->expects($this->once())->method('purgeAll');
        $this->purger->expects($this->never())->method('purge');
        $this->result->expects($this->once())->method('setData')->with(['success' => true]);

        $this->controller->execute();
    }

    public function testWrongSignaturePurgesNothing(): void
    {
        $this->givenRequest($this->fixture(), true, 'incorrect-signature');

        $this->purger->expects($this->never())->method('purge');
        $this->result->expects($this->once())->method('setData')->with(['success' => false]);

        $this->controller->execute();
    }

    public function testMissingSignatureHeaderIsRefusedNotAnError(): void
    {
        $this->givenRequest($this->fixture(), true, null);

        $this->purger->expects($this->never())->method('purge');
        $this->result->expects($this->once())->method('setData')->with(['success' => false]);

        $this->controller->execute();
    }

    public function testEmptySecretRefusesEvenACorrectlySignedRequest(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('webhookSecret')->willReturn('');
        $config->method('isWebhookSignatureValidationEnabled')->willReturn(true);
        $this->config = $config;
        $this->setUpControllerWith($config);
        $this->givenRequest($this->fixture(), null, hash_hmac('sha1', $this->fixture(), ''));

        $this->purger->expects($this->never())->method('purge');

        $this->controller->execute();
    }

    private function setUpControllerWith(Config $config): void
    {
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $resultFactory = $this->createMock(JsonFactory::class);
        $resultFactory->method('create')->willReturn($this->result);

        $this->controller = new Clean(
            $context,
            $resultFactory,
            new JsonSerializer(),
            $this->purger,
            $config
        );
    }

    /**
     * @param bool|null $validate null: leave the config mock as it is
     * @param string|null|false $signature false: sign correctly, null: no header
     */
    private function givenRequest(string $body, ?bool $validate, string|null|false $signature = false): void
    {
        if ($validate !== null) {
            $this->config->method('isWebhookSignatureValidationEnabled')->willReturn($validate);
        }
        $this->request->method('getContent')->willReturn($body);

        $this->request->method('getHeader')->with('Webhook-Signature')->willReturn(match (true) {
            $signature === null => false,
            $signature === false => hash_hmac('sha1', $body, self::SECRET),
            default => $signature,
        });
    }

    private function fixture(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../_files/story_webhook.json');
    }
}
