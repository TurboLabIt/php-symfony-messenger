<?php
namespace TurboLabIt\MessengersBundle;

use stdClass;
use Symfony\Component\HttpFoundation\Request;


/**
 * 📚 https://github.com/TurboLabIt/php-symfony-messenger/blob/main/docs/facebook.md
 */
class FacebookPageMessenger extends BaseMessenger
{
    const SERVICE_NAME  = self::SERVICE_FACEBOOK;
    // 📚 https://developers.facebook.com/documentation/development/graph-api/changelog
    const API_VERSION   = 'v27.0';
    const ENDPOINT      = 'https://graph.facebook.com/' . self::API_VERSION . '/##PAGE-ID##/feed';
    const ENDPOINT_PHOTOS = 'https://graph.facebook.com/' . self::API_VERSION . '/##PAGE-ID##/photos';
    const WEBURL        = 'https://www.facebook.com/##PAGE-ID##/posts/';


    public function sendMessage(?string $message, array $arrParams = []) : string
    {
        if( !$this->isEnabled('Facebook') ) {
            return 'facebook-messenger-is-disable';
        }

        $endpoint   = str_replace('##PAGE-ID##', $this->arrConfig["Facebook"]["page"]["id"], static::ENDPOINT);
        $arrParams  = array_merge([
            "message"       => $message,
            "access_token"  => $this->arrConfig["Facebook"]["page"]["token"]
        ], $arrParams);

        $result = $this->apiCall($endpoint, $arrParams);
        if( empty($result->id) ) {
            throw new FacebookException("No valid postId returned by the Facebook endpoint");
        }

        // this is the ID of the new post
        return $result->id;
    }


    public function sendUrl(string $url, array $arrParams = []) : string
    {
        return
            $this->sendMessage(null, array_merge([
                "link" => $url
            ], $arrParams));
    }


    /**
     * A photo post: the image full width, with a text. A link in the text is clickable, but it gets no preview card: a
     * click on the image opens Facebook's viewer. Facebook downloads the image from its address, which must be public:
     * 4 MB at most, and a PNG over 1 MB may come out pixelated
     * 📚 https://developers.facebook.com/docs/graph-api/reference/page/photos/
     */
    public function sendImage(string $imageUrl, ?string $caption = null, array $arrParams = []) : string
    {
        if( !$this->isEnabled('Facebook') ) {
            return 'facebook-messenger-is-disable';
        }

        $endpoint   = str_replace('##PAGE-ID##', $this->arrConfig["Facebook"]["page"]["id"], static::ENDPOINT_PHOTOS);
        $arrParams  = array_merge([
            "url"           => $imageUrl,
            "caption"       => $caption,
            "access_token"  => $this->arrConfig["Facebook"]["page"]["token"]
        ], $arrParams);

        $result = $this->apiCall($endpoint, $arrParams);

        // "id" is the photo, "post_id" the post that shows it
        if( empty($result->post_id) ) {
            throw new FacebookException("No valid postId returned by the Facebook endpoint");
        }

        return $result->post_id;
    }


    public function getPageUrl() : string
        { return str_ireplace('##PAGE-ID##', $this->arrConfig["Facebook"]["page"]["id"], static::WEBURL); }


    public function buildMessageUrl(string|int $postId) : string { return "https://www.facebook.com/$postId"; }


    protected function apiCall(string $endPoint, array $arrParam, string $method = Request::METHOD_POST, array $arrHeaders = []) : stdClass
    {
        $this->lastResponse = $this->httpClient->request($method, $endPoint, [
            "headers" => array_merge([
                "Content-Type" => "application/json"
            ], $arrHeaders),
            "query" => $arrParam
        ]);

        $content = $this->lastResponse->getContent(false);

        if( empty($content) ) {
            throw new FacebookException("Empty response from the Facebook endpoint");
        }

        $oJson = json_decode($content);

        if( empty($oJson) ) {
            throw new FacebookException("JSON response decoding error");
        }

        if( !empty($oJson->error) ) {
            throw new FacebookException($oJson->error->message);
        }

        return $oJson;
    }
}
