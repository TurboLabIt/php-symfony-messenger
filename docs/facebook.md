# Post a message to a page

📚 [Facebook Pages API](https://developers.facebook.com/documentation/pages-api)

1. register on [developers.facebook.com](https://developers.facebook.com)
2. [create an app](https://developers.facebook.com/apps/creation/): choose `Other` -> `Business`, don't link any "Business portfolio" ([Meta's guide to this path](https://developers.facebook.com/documentation/development/create-an-app/other-app-types))
3. 🏁 as soon as you reach `Add products to your app`, the app is ready
4. [open the Graph Explorer](https://developers.facebook.com/tools/explorer)
5. from the `Meta App` dropdown, select your just-created-app
6. grant the following permissions: `pages_manage_metadata`, `pages_manage_posts`, `pages_read_engagement`, `pages_show_list`
7. from the `User or Page` dropdown, select `Get Page Access Token` | this will start a wizard to grant access to the page you want to post to
8. from the `User or Page` dropdown, select your Page
9. click `Generate Access Token`

Submit and you'll get the `id` and `name` of the Page:

````json
{
    "id": "10...45",
    "name": "TLI Test Channel"
}
````

This is a SHORT-LIVED (~2 hours) token. Input it into the [Access Token Debugger](https://developers.facebook.com/tools/debug/accesstoken/) and click `Extend Access Token`. This generates a LONG-LIVED (~2 months) token.

Now go back to the Graph Explorer. From the `User or Page` dropdown, select `User Token`. Submit and you'll get your own `user-id`:

````json
{
  "id": "10...99",
  "name": "Gianluigi NeverEnough Zanettini"
}
````

Customize this cURL request and fire it away:

````shell
curl -i -X GET "https://graph.facebook.com/v27.0/{user-id}/accounts?access_token={long-lived-access-token}"
````

This will return a JSON listing your Pages (`data`), each with its own `access_token`. The one of your Page should be never-expiring: test it with the [Access Token Debugger](https://developers.facebook.com/tools/debug/accesstoken/) and you should get:

> Expires: Never
>
> Data Access Expires: 1719608325 (in about 3 months)

(don't mind the `Data Access Expires`: it's not needed just to post)

⚠️ "Never" has its exceptions: a new password on your Facebook account, or a security measure by Facebook, invalidates the token. Every call then fails with `Error validating access token: The session has been invalidated because the user changed their password or Facebook has changed the session for security reasons.`: start over and generate a new one.

1. copy [the variables](https://github.com/TurboLabIt/php-symfony-messenger/blob/main/.env) to your local `.env` file.
2. assign the never-expiring token (the last one) and page ID values to the variables

You can now post a message on the page with

````php
$messenger->sendMessage($messageText);
````

Or share a URL:

````php
$messenger->sendUrl('https://turbolab.it');
````

Or post an image, full width, with a text:

````php
$messenger->sendImage('https://turbolab.it/image.png', "My title\nhttps://turbolab.it");
````

A URL in the text is clickable, but there is no preview card: a click on the image opens Facebook's viewer. Facebook downloads the image from its address, so it must be public. [4 MB at most, and a PNG over 1 MB may come out pixelated](https://developers.facebook.com/docs/graph-api/reference/page/photos/).

👉 [Check the example here](https://github.com/TurboLabIt/php-symfony-messenger/blob/main/tests/FacebookTest.php)


## Graph API version

The messenger uses the version set in [FacebookPageMessenger::API_VERSION](https://github.com/TurboLabIt/php-symfony-messenger/blob/main/src/FacebookPageMessenger.php).

When a version is about to expire, Meta sends an "Upgrade Reminder" e-mail. The calls don't stop on that day: Facebook runs them as the oldest version still available, so only a change to the endpoint could break them. To upgrade:

1. check the [changelogs](https://developers.facebook.com/documentation/development/graph-api/changelog) of the newer versions for changes to `POST /{page-id}/feed` and `POST /{page-id}/photos`, the only endpoints used here
2. update the constant, and the version in the cURL request above
