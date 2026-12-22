<?php
declare(strict_types=1);
/* Every option on the settings pages. Add one here and it gets a form field, a default and storage.
   Format: key => [type, label, default, help, extra]. Types: text number bool select area secret order banner zone */
function setting_groups(): array {
    $show = ['none' => 'None', 'question' => 'Question and answer', 'image' => 'Image with letters', 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'Google reCAPTCHA v2 (checkbox)'];
    return [
    'general' => ['General', [
        'site_name' => ['text', 'Site name', 'IMNS', 'Shown in the header, page titles and feed.'],
        'tagline' => ['text', 'Tagline', 'Code development and Linux administration', 'The line under the site name.'],
        'description' => ['area', 'Site description', '', 'One or two sentences for search engines and link previews. The tagline is used if this is blank.'],
        'site_url' => ['text', 'Site address', '', 'Full address with https://, used in the feed, sitemap and emails.'],
        'admin_email' => ['text', 'Notification email', '', 'Where comment notices go. Readers never see it.'],
        'timezone' => ['zone', 'Time zone', 'America/Chicago', 'Dates are stored in UTC, so you can change this at any time.'],
        'date_format' => ['select', 'Date format', 'm-d-Y', '', ['m-d-Y' => '12-31-2026', 'd-m-Y' => '31-12-2026', 'Y-m-d' => '2026-12-31', 'M j, Y' => 'Dec 31, 2026', 'j M Y' => '31 Dec 2026']],
        'time_format' => ['select', 'Time format', 'h:i A', '', ['h:i A' => '08:14 PM', 'H:i' => '20:14']],
        'week_start' => ['select', 'Calendar week starts on', '0', '', ['0' => 'Sunday', '1' => 'Monday']],
        'revisions_keep' => ['number', 'Versions to keep per post', '25', 'Older ones are removed when you save. 0 keeps every version.'],
        'offline' => ['bool', 'Take the site offline', '0', 'Visitors see the message below. You can still browse while logged in.'],
        'offline_message' => ['area', 'Offline message', 'The board is down for maintenance. Please check back soon.', ''],
    ]],
    'layout' => ['Layout and style', [
        'scheme' => ['select', 'Color scheme', 'blue', '', ['blue' => 'Classic blue', 'graphite' => 'Graphite', 'green' => 'Phosphor green', 'burgundy' => 'Burgundy']],
        'theme' => ['select', 'Light or dark', 'auto', '', ['auto' => "Follow the reader's device", 'light' => 'Always light', 'dark' => 'Always dark']],
        'header_style' => ['select', 'Header', 'art', '', ['art' => 'Built-in terminal and server artwork', 'image' => 'My banner image', 'plain' => 'Plain gradient']],
        'banner_file' => ['banner', 'Banner image', '', 'Fills the header, 128 px tall. About 1180 x 128 works best.'],
        'home_full' => ['number', 'Full entries on the front page', '2', ''],
        'home_comments' => ['bool', 'Show comments under the newest entry on the front page', '1', ''],
        'list_size' => ['number', 'Posts per page in the post list', '10', ''],
        'hot_replies' => ['number', 'Replies for an orange "hot" folder', '15', ''],
        'sidebar' => ['order', 'Sidebar boxes', 'about,cats,recent,poll,cal,tags', 'Boxes appear from the lowest number to the highest. Use 0 to hide one.', ['about' => 'About', 'cats' => 'Categories', 'recent' => 'Recent comments', 'poll' => 'Poll', 'cal' => 'Calendar', 'tags' => 'Tags', 'links' => 'Links', 'custom' => 'Custom box']],
        'links' => ['area', 'Links box', "Arch Wiki | https://wiki.archlinux.org/\nPHP manual | https://www.php.net/manual/en/", 'One per line: Label | https://address'],
        'custom_title' => ['text', 'Custom box title', '', ''],
        'custom_html' => ['area', 'Custom box HTML', '', 'Shown as is. Scripts are blocked by the security policy.'],
        'show_online' => ['bool', 'Show the "What\'s going on?" box', '1', ''],
        'footer_text' => ['text', 'Footer text', '', 'For example a copyright line.'],
    ]],
    'comments' => ['Comments', [
        'comments_on' => ['bool', 'Allow new comments', '1', 'Turning this off closes comments on every post. Each post also has its own setting.'],
        'comments_show' => ['bool', 'Show existing comments', '1', 'Turn this off as well to remove comments from the site completely. Nothing is deleted.'],
        'moderation' => ['select', 'Approval', 'first', '', ['none' => 'Post right away', 'first' => "Hold each person's first comment", 'all' => 'Hold every comment']],
        'require_email' => ['bool', 'Require an email address', '1', 'Emails are never shown. They are used for Gravatar and for recognizing returning readers.'],
        'comment_gravatar' => ['bool', 'Show Gravatars for commenters', '1', "Sends a hash of the commenter's email to gravatar.com when the page loads."],
        'close_days' => ['number', 'Close comments after this many days', '0', '0 keeps them open.'],
        'max_length' => ['number', 'Longest comment, in characters', '5000', ''],
        'max_links' => ['number', 'Hold a comment with more links than', '2', ''],
        'flood_seconds' => ['number', 'Seconds between comments from one address', '30', ''],
        'blocked_words' => ['area', 'Send to spam if it contains', '', 'One word, phrase, email or IP address per line.'],
        'notify' => ['bool', 'Email me about new comments', '0', "Uses PHP's mail(), so the server needs a working mail setup."],
    ]],
    'captcha' => ['Captcha', [
        'captcha' => ['select', 'Captcha for comments', 'image', 'You never see it while logged in. A hidden trap field and a minimum typing time are always active.', $show],
        'captcha_questions' => ['area', 'Questions', "What command lists files in a directory? | ls\nWhat is the name of the superuser account on Linux? | root", 'For "Question and answer". One per line: Question | answer. Separate accepted answers with a comma.'],
        'captcha_length' => ['number', 'Letters in the image', '5', 'For "Image with letters". 4 to 8.'],
        'captcha_site_key' => ['text', 'Site key', '', 'For Turnstile, hCaptcha or reCAPTCHA. You get both keys from the provider.'],
        'captcha_secret' => ['secret', 'Secret key', '', 'Stored but never shown again. Leave blank to keep the current one.'],
    ]],
    'feeds' => ['Feed and search engines', [
        'feed_on' => ['bool', 'Publish an RSS feed', '1', 'At /feed.xml'],
        'feed_full' => ['bool', 'Put full posts in the feed', '1', 'Otherwise the feed has excerpts only.'],
        'feed_count' => ['number', 'Posts in the feed', '15', ''],
        'noindex' => ['bool', 'Ask search engines not to list this site', '0', 'Useful until you are ready to launch.'],
    ]]];
}
function setting_defaults(): array {
    static $d = null;
    if ($d === null) { $d = ['nav_menu' => "Home | /\nAll posts | /posts\nCategories | #cats\nPoll | #poll\nAbout | #about\nWho's online | #online"]; // edited under Site options > Menu bar
        foreach (setting_groups() as [, $f]) foreach ($f as $k => $x) $d[$k] = $x[2]; }
    return $d;
}
