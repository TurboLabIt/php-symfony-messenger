<?php
namespace TurboLabIt\MessengersBundle;

use Symfony\Component\HttpFoundation\Response;
use TurboLabIt\MessengersBundle\Controller\LinkedInController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;


/**
 * 📚 https://github.com/TurboLabIt/php-symfony-messenger/blob/main/docs/linkedin.md
 */
class LinkedInPageMessenger extends BaseMessenger
{
    const SERVICE_NAME              = self::SERVICE_LINKEDIN;
    const TOKEN_RESPONSE_FILENAME   = 'linkedin_token_response.json';
    const OAUTH_STATE_FILENAME      = 'linkedin_oauth_state.txt';
    const OAUTH_STATE_TTL_SECONDS   = 600; // 10 min: the admin round-trip through LinkedIn is quick
    const API_VERSION               = '202605';
    const WEBURL                    = 'https://www.linkedin.com/';

    protected array $arrPermissions = ["w_organization_social"];


    public function getOAuthRequiredRoles() : array { return  $this->arrConfig["LinkedIn"]["oAuthRequiredRoles"]; }


    public function getAuthCodeUrl(string $returnToUrl) : string
    {
        $clientId       = $this->arrConfig['LinkedIn']['clientId'];
        $state          = $this->generateAndStoreOAuthState();
        $returnToUrl    = urlencode($returnToUrl);

        return "https://www.linkedin.com/oauth/v2/authorization?response_type=code&client_id=$clientId&" .
                    "redirect_uri=$returnToUrl&state=$state&scope=" . implode('%20', $this->arrPermissions);
    }


    /**
     * OAuth CSRF protection: mint a CSPRNG `state`, persist it server-side, and
     * append it to the authorization URL. The callback must return the exact same value (see
     * verifyAndConsumeOAuthState) — without it nothing binds the callback to an admin-initiated flow,
     * so a crafted link could make the site exchange an attacker's `code`. Stored in var/ rather than
     * the session because the app firewall is stateless (same reason the access token lives there);
     * it is not a long-term secret — it is a single-use, short-lived URL parameter.
     */
    protected function generateAndStoreOAuthState() : string
    {
        $state = bin2hex(random_bytes(32));
        file_put_contents($this->getVarDirPath(static::OAUTH_STATE_FILENAME), $state);
        return $state;
    }


    /**
     * Verify the `state` returned on the callback against the stored one, then consume it (single-use).
     * Fail-closed: throws unless a non-expired stored state matches exactly (constant-time compare).
     */
    public function verifyAndConsumeOAuthState(?string $state) : void
    {
        $path   = $this->getVarDirPath(static::OAUTH_STATE_FILENAME);
        $exists = is_file($path);
        $stored = $exists ? trim((string)file_get_contents($path)) : '';
        $fresh  = $exists && ( time() - (int)filemtime($path) ) <= static::OAUTH_STATE_TTL_SECONDS;

        // single-use: always consume the stored state, whatever the outcome
        if( $exists ) {
            @unlink($path);
        }

        if( $stored === '' || !$fresh || !is_string($state) || $state === '' || !hash_equals($stored, $state) ) {
            throw new LinkedInException("Invalid, missing or expired OAuth state — restart the LinkedIn authorization");
        }
    }


    public function exchangeAuthCodeForToken(string $code, string $returnToUrl) : static
    {
        $this->lastResponse =
            $this->httpClient->request('POST', 'https://www.linkedin.com/oauth/v2/accessToken', [
                "body"  => [
                    "grant_type"    => "authorization_code",
                    "code"          => $code,
                    "redirect_uri"  => $returnToUrl,
                    "client_id"     => $this->arrConfig['LinkedIn']['clientId'],
                    "client_secret" => $this->arrConfig['LinkedIn']['clientSecret']
                ]
            ]);

        $content = $this->lastResponse->getContent(false);

        if( empty($content) || $this->lastResponse->getStatusCode() != Response::HTTP_OK ) {
            throw new LinkedInException("LinkedIn oAuth error: $content");
        }

        $oJson = json_decode($content);
        foreach(['access_token', 'expires_in', 'scope'] as $key) {

            if( empty($oJson->$key) ) {
                throw new LinkedInException("LinkedIn oAuth error: ##$key## is empty");
            }
        }

        $tokenResponseFilePath = $this->getVarDirPath(static::TOKEN_RESPONSE_FILENAME);
        file_put_contents($tokenResponseFilePath, json_encode($oJson, JSON_PRETTY_PRINT));
        return $this;
    }


    protected function getTokenResponseFromFile() : \stdClass
    {
        $path       = $this->getVarDirPath(static::TOKEN_RESPONSE_FILENAME);
        $authUrl    = $this->urlGenerator->generate(LinkedInController::ROUTE_NAME_START, [], UrlGeneratorInterface::ABSOLUTE_URL);

        if( !file_exists($path) ) {
            throw (new LinkedInException("The Bearer token file ##$path## does not exist"))
                ->addTokenRenewalUrlToMessage($authUrl);
        }

        $content = file_get_contents($path);

        if( empty($content) ) {
            throw (new LinkedInException("The Bearer token file ##$path## is empty"))
                ->addTokenRenewalUrlToMessage($authUrl);
        }

        $oJson = json_decode($content);

        if( empty($oJson->access_token) ) {
            throw (new LinkedInException("The Bearer token file ##$path## doesn't decode"))
                ->addTokenRenewalUrlToMessage($authUrl);
        }


        $renewed = $this->renewIfExpired($oJson, $path);
        if($renewed) {
            return $this->getTokenResponseFromFile();
        }

        return $oJson;
    }


    protected function renewIfExpired(\stdClass $oJson, string $path) : bool
    {
        $fileModTime    = filemtime($path);
        $daysOld        = (time() - $fileModTime) / (60 * 60 * 24);

        if($daysOld <= 45) {
            return false;
        }

        $this->lastResponse =
            $this->httpClient->request('POST', 'https://www.linkedin.com/oauth/v2/accessToken', [
                "body"  => [
                    "grant_type"    => "refresh_token",
                    "refresh_token" => $oJson->refresh_token,
                    "client_id"     => $this->arrConfig['LinkedIn']['clientId'],
                    "client_secret" => $this->arrConfig['LinkedIn']['clientSecret']
                ]
            ]);

        $content = $this->lastResponse->getContent(false);

        if( empty($content) || $this->lastResponse->getStatusCode() != Response::HTTP_OK ) {
            throw new LinkedInException("LinkedIn renew error: $content");
        }

        $oJson = json_decode($content);
        foreach(['access_token', 'expires_in', 'scope'] as $key) {

            if( empty($oJson->$key) ) {
                throw new LinkedInException("LinkedIn renew error: ##$key## is empty");
            }
        }

        $tokenResponseFilePath = $this->getVarDirPath(static::TOKEN_RESPONSE_FILENAME);
        file_put_contents($tokenResponseFilePath, json_encode($oJson, JSON_PRETTY_PRINT));

        return true;
    }


    /**
     * A link post: since 2024 LinkedIn shows the card of an organic (unpaid) post with a link as a small thumbnail
     * beside the title, whatever the image; only Sponsored Content keeps the large card
     * (https://www.linkedin.com/help/lms/answer/a1689427). For a large image, see sendUrlWithAttachedImage()
     */
    public function sendUrl(string $title, string $url, ?string $imageUrl = null) : ?string
    {
        if( !$this->isEnabled('LinkedIn') ) {
            return 'linkedin-messenger-is-disable';
        }

        $oArticle = (object)[
            "source"    => $url,
            "thumbnail" => empty($imageUrl) ? null : $this->uploadImage($imageUrl),
            "title"     => $this->messageEncoder($title)
        ];

        if( empty($oArticle->thumbnail) ) {
            unset($oArticle->thumbnail);
        }

        // https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api?tabs=http#article-post-creation-sample-request
        $oMessage = $this->buildPost($this->getEnvTag(), (object)["article" => $oArticle]);
        $oMessage->contentLandingPage = $url;

        return $this->createPost($oMessage);
    }


    /**
     * An image post: the image full width, with the title and the link in the text. A click on the image opens
     * LinkedIn's image viewer: only the link in the text leads to the page
     */
    public function sendUrlWithAttachedImage(string $title, string $url, string $imageUrl) : ?string
    {
        if( !$this->isEnabled('LinkedIn') ) {
            return 'linkedin-messenger-is-disable';
        }

        $title = $this->messageEncoder($title);

        // https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/images-api#create-image-content
        // the link right below the title: LinkedIn folds a long text after its first lines ("…more")
        $oMessage =
            $this->buildPost($this->getEnvTag() . $title . "\n" . $url, (object)[
                "media" => (object)[
                    "id"        => $this->uploadImage($imageUrl),
                    "altText"   => $title
                ]
            ]);

        return $this->createPost($oMessage);
    }


    /**
     * The Posts API reads the commentary as "little" text, where these characters are markup unless escaped with a
     * backslash, used as markup or not: the "[DEV]" tag, the parentheses of a title, an underscore in a URL
     * 📚 https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/little-text-format
     */
    public static function escapeLittleText(string $text) : string { return addcslashes($text, '\\|{}@[]()<>#*_~'); }


    // https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api
    protected function buildPost(string $plainText, object $content) : object
    {
        $isProd = $this->isProd();

        return (object)[
            "author"            => "urn:li:organization:" . $this->arrConfig['LinkedIn']['organizationId'],
            "commentary"        => static::escapeLittleText($plainText),
            // outside production: visible to logged-in members only, and in nobody's feed
            "visibility"        => $isProd ? "PUBLIC" : "LOGGED_IN",
            "distribution"      => (object)[
                "feedDistribution"  => $isProd ? "MAIN_FEED" : "NONE",
            ],
            "content"           => $content,
            "lifecycleState"    => "PUBLISHED"
        ];
    }


    protected function createPost(object $oMessage) : ?string
    {
        $this->lastResponse =
            $this->httpClient->request('POST', 'https://api.linkedin.com/rest/posts', [
                "headers"   => $this->getRequestHeader(),
                "json"      => $oMessage
            ]);

        $content = $this->lastResponse->getContent(false);
        $httpStatusCode = $this->lastResponse->getStatusCode();

        if( $httpStatusCode != Response::HTTP_CREATED ) {
            throw new LinkedInException("The LinkedIn endpoint returned an HTTP $httpStatusCode error: $content");
        }

        $arrHeaderId = $this->lastResponse->getHeaders(false)["x-restli-id"] ?? null;
        return empty($arrHeaderId[0]) ? null : $arrHeaderId[0];
    }


    public function uploadImage(string $imageUrl) : string
    {
        if( !$this->isEnabled('LinkedIn') ) {
            return 'linkedin-messenger-is-disable';
        }

        // https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/images-api
        $oMessage = (object)[
            "initializeUploadRequest" => (object)[
                "owner" => "urn:li:organization:" . $this->arrConfig['LinkedIn']['organizationId']
            ]
        ];

        $this->lastResponse =
            $this->httpClient->request('POST', 'https://api.linkedin.com/rest/images?action=initializeUpload', [
                "headers"   => $this->getRequestHeader(),
                "json"      => $oMessage
            ]);

        $content = $this->lastResponse->getContent(false);
        $httpStatusCode = $this->lastResponse->getStatusCode();

        if( $httpStatusCode != Response::HTTP_OK ) {

            $renewalUrl = $this->urlGenerator->generate(LinkedInController::ROUTE_NAME_START, [], UrlGeneratorInterface::ABSOLUTE_URL);

            throw
                (new LinkedInException(
                    "The LinkedIn images endpoint returned an HTTP $httpStatusCode error: $content", $httpStatusCode
                ))
                ->setResponse($content)
                ->addTokenRenewalUrlToMessage($renewalUrl);
        }

        $oJsonResponse = json_decode($content);

        if( empty($oJsonResponse->value->uploadUrl) || empty($oJsonResponse->value->image) ) {
            throw new LinkedInException("The LinkedIn images endpoint didn't provide the upload URL");
        }

        $imageUrn = $oJsonResponse->value->image;

        // https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/vector-asset-api?view=li-lms-2024-10#upload-the-image
        $this->lastResponse =
            $this->httpClient->request('PUT', $oJsonResponse->value->uploadUrl, [
                "headers" => array_merge($this->getRequestHeader(), [
                    'Content-Type' => '',
                ]),
                "body" => file_get_contents($imageUrl)
            ]);

        $content = $this->lastResponse->getContent(false);
        $httpStatusCode = $this->lastResponse->getStatusCode();

        if( $httpStatusCode != Response::HTTP_CREATED ) {
            throw new LinkedInException("The LinkedIn image upload endpoint returned an HTTP $httpStatusCode error: $content");
        }

        return $imageUrn;
    }


    public function buildNewMessageUrl(string $postUrn) : string
    {
        $lastColonPos   = strrpos($postUrn, ":");
        $messageId      = substr($postUrn, $lastColonPos + 1);
        return static::WEBURL . 'feed/update/urn:li:share:' . $messageId;
    }


    protected function getRequestHeader() : array
    {
        return [
            "Authorization"             => "Bearer " . $this->getTokenResponseFromFile()->access_token,
            // Ensure you include the request header "Content-Type": "application/json"
            "Content-Type"              => "application/json",
            // All APIs require the request header LinkedIn-Version: {Version in YYYYMM format}.
            "LinkedIn-Version"          => static::API_VERSION,
            // All APIs require the request header
            "X-Restli-Protocol-Version" => "2.0.0"
        ];
    }
}
