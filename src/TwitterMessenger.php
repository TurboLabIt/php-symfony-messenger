<?php
namespace TurboLabIt\MessengersBundle;

use Abraham\TwitterOAuth\TwitterOAuth;


/**
 * 📚 https://github.com/TurboLabIt/php-symfony-messenger/blob/main/docs/twitter.md
 */
class TwitterMessenger extends BaseMessenger
{
    const SERVICE_NAME = self::SERVICE_TWITTER;

    protected TwitterOAuth $twitterOAuth;


    #[\Override]
    protected function init(): void
    {
        $oConfig = (object)$this->arrConfig["Twitter"];
        $this->twitterOAuth = new TwitterOAuth(
            $oConfig->apiKey, $oConfig->apiSecret, $oConfig->accessToken, $oConfig->accessTokenSecret
        );
    }


    public function sendMessage(?string $message) : string
    {
        if( !$this->isEnabled('Twitter') ) {
            return 'twitter-messenger-is-disable';
        }

        $tag = $this->getEnvTag();
        if( !empty($tag) ) {
            $message = "$tag $message";
        }

        $oJson =
            $this->twitterOAuth->post("tweets", [
                "text" => $this->messageEncoder($message)
            ]);

        $httpStatus = $this->twitterOAuth->getLastHttpCode();

        if( $httpStatus < 200 || $httpStatus > 299 ) {
            // not every error has them: a proxy's 503 isn't even JSON
            throw new TwitterException( ($oJson->title ?? "HTTP $httpStatus") . ": " . ($oJson->detail ?? '<no detail>') );
        }

        $tweetId = $oJson->data->id ?? null;
        if( empty($tweetId) ) {
            throw new TwitterException("No valid postId returned by the Twitter endpoint");
        }

        return $tweetId;
    }


    public function getPageUrl() : string
    {
        $handle = trim($this->arrConfig["Twitter"]["id"], '@');
        return 'https://twitter.com/' . $handle;
    }


    public function buildMessageUrl(string|int $postId) : string
        { return $this->getPageUrl() . "/status/" . $postId; }
}
