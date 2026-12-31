<?php
namespace TurboLabIt\MessengersBundle\Tests;

use PHPUnit\Framework\Attributes\Depends;
use TurboLabIt\MessengersBundle\FacebookPageMessenger;


class FacebookTest extends BaseT
{
    const TESTED_SERVICE_FQN    = 'TurboLabIt\MessengersBundle\FacebookPageMessenger';
    const SAMPLE_POST_ID        = '101440452292345_439921855229876';

    public function testInstance() : FacebookPageMessenger { return $this->getInstance(); }


    #[Depends('testInstance')]
    public function testPageUrl(FacebookPageMessenger $messenger)
    {
        $pageUrl = $messenger->getPageUrl();
        $this->assertNotEquals(FacebookPageMessenger::WEBURL, $pageUrl);
    }


    #[Depends('testInstance')]
    public function testSendMessageToPage(FacebookPageMessenger $messenger)
    {
        $messageText = '📚 Come installare Symfony su Windows: la video-Guida Definitiva';
        //$messageHtml = '<b><a href="https://turbolab.it/2561">' . $messageText . '</a></b>';

        $newPostId = $messenger->sendMessage($messageText);

        $this->assertIsString($newPostId);
        $this->assertGreaterThanOrEqual( mb_strlen(static::SAMPLE_POST_ID), mb_strlen($newPostId));

        return $newPostId;
    }


    #[Depends('testInstance')]
    public function testSendUrlToPage(FacebookPageMessenger $messenger)
    {
        $newPostId = $messenger->sendUrl('https://turbolab.it/2561');

        $this->assertIsString($newPostId);
        $this->assertGreaterThanOrEqual( mb_strlen(static::SAMPLE_POST_ID), mb_strlen($newPostId));
    }


    #[Depends('testInstance')]
    public function testSendImageToPage(FacebookPageMessenger $messenger)
    {
        $newPostId = $messenger->sendImage('https://turbolab.it/images/logo/turbolab.it.png', "TurboLab.it\nhttps://turbolab.it");

        $this->assertIsString($newPostId);
        $this->assertGreaterThanOrEqual( mb_strlen(static::SAMPLE_POST_ID), mb_strlen($newPostId));
    }


    #[Depends('testSendMessageToPage')]
    public function testMessageUrl(string|int $newPostId)
    {
        $newMessageUrl = $this->getInstance()->buildMessageUrl($newPostId);
        $this->assertEquals("https://www.facebook.com/$newPostId", $newMessageUrl);
    }
}
