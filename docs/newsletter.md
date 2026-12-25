# Software on the Web Weekly

## Deployment

Apply normal Laravel migrations and refresh the route, configuration and view caches. The existing Laravel scheduler should run every minute. In aaPanel use the site's PHP 8.4 binary at `/www/server/php/84/bin/php`. No additional queue worker is needed for drafts.

Use the existing EMAILOCTOPUS_API_KEY and EMAILOCTOPUS_LIST_ID settings. The key must support [EmailOctopus API v2](https://emailoctopus.com/api-documentation/v2) campaign reads. The subscriber sync continues to use its current API version. Configure Laravel mail for administrator tests.

The first issue can be recreated after deployment by selecting December 14, 2026 under Admin → Newsletters, or by running `php artisan newsletter:draft 2026-12-14`. Its 38 candidates were captured from the [public week 51 archive](https://softwareontheweb.com/week/2026/51). Existing drafts are preserved.

## Weekly workflow

1. Monday at 9 AM New York time, the scheduler prepares the previous Monday–Sunday issue using the site's publication dates. Manual generation accepts any date in a completed week. The starter copy uses product descriptions and requires editorial review.
2. Edit the picks, pricing references, intro and closing question. Leave the comparison and tip blank to omit them. Save before previewing. Verify all product links and artwork. Test email goes only to the signed-in administrator. No mailing list is contacted.
3. Approve the saved revision to unlock the HTML download. Any saved edits reset approval. Replace any prior export in EmailOctopus after editing.
4. In EmailOctopus create a custom HTML campaign. Use the exact campaign name, subject and preview text shown in Laravel. Select only the configured list. Verify the sender, reply-to, postal address, unsubscribe link, click tracking and mobile rendering with an EmailOctopus test. Send or schedule manually after final review. Suggested time is Tuesday at 10 AM New York time.
5. Once sent, use Verify sent campaign & publish. Leave the ID empty to look for one matching campaign in the latest 100 or enter the campaign UUID. Laravel checks the name, subject, list, status and send time. The archive uses the approved Laravel copy, so make edits in Laravel before exporting.
6. Reports refresh daily at 07:15 UTC for the first 29 days. The last snapshot and per-link click counts remain stored locally. Use the refresh button for an immediate update.

No scheduled task delivers a campaign. No draft is public. Separate EmailOctopus campaigns created outside Laravel are never sent by this integration.
