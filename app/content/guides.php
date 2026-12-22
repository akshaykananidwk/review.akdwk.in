<?php
declare(strict_types=1);

/**
 * DRAFT - NOT PUBLISHED. No page, route or sitemap entry loads this file.
 *
 * Must be corrected before it is wired up: the text says that asking for
 * a rating first and sending only satisfied customers to Google is
 * allowed. It is not. Google's policy forbids merchants to "selectively
 * solicit positive reviews", to ask for specific content (including
 * naming staff), and to set staff a number of reviews to collect:
 * https://support.google.com/contributionpolicy/answer/7400114
 * The review-count and response-rate figures are also unsourced.
 */

/**
 * Guide articles — the site's organic search surface.
 *
 * Why this file exists: before it, the whole site was five indexable
 * URLs (home, register, demo, privacy, terms). Four of those are
 * transactional or legal and nobody searches for them, so Search
 * Console reported effectively zero impressions. Impressions are a
 * function of how many pages rank for how many queries; with five pages
 * there was nothing to rank.
 *
 * These are written for what a shop owner in Gujarat actually types
 * into Google — "google review kaise badhaye", "review qr code", "fake
 * review" — in English, because that is the language the queries are
 * typed in even when the person speaks Gujarati.
 *
 * Deliberately NOT a template with a city token swapped in. Google
 * calls that a doorway page and demotes the whole site for it. Each
 * entry below is a distinct answer to a distinct question.
 *
 * Bodies use NOWDOC so that PHP never interpolates stray $ or braces.
 */

return [

'how-to-get-more-google-reviews' => [
    'title' => 'How to Get More Google Reviews for Your Business',
    'meta_title' => 'How to Get More Google Reviews for Your Business (2027 Guide)',
    'description' => 'Nine methods that actually bring in Google reviews for a local shop, hotel, clinic or service business in India — ranked by how many reviews each one really produces.',
    'updated' => '2026-12-21',
    'read_minutes' => 7,
    'intro' => 'Most owners ask for reviews once, get three, and give up. The businesses with 400 reviews are not luckier — they ask every single customer, at the one moment the customer is willing. Here is what works, in order.',
    'body' => <<<'HTML'
<h2>Why almost nobody leaves you a review</h2>
<p>A happy customer is not withholding a review out of spite. They simply never had a moment where leaving one took less than fifteen seconds. Think about what you are really asking: open Google, search the right business name out of four similar ones, scroll past the photos, find the star row, tap it, type something, submit. That is a two-minute errand you are asking someone to run for free, usually after they have already paid and walked out of the door.</p>
<p>Every method below works by shortening that errand. The shorter it gets, the more reviews arrive. That is the whole science of it.</p>

<h2>1. Ask at the moment of payment, not after</h2>
<p>The single highest-yield moment is while the customer is still standing at your counter, card or phone in hand, before they turn to leave. They are already stationary, already holding their phone, and the service is fresh. An hour later they are in traffic, and the next day the memory has flattened out.</p>
<p>Restaurants: with the bill. Salons: while the chair is being turned around. Clinics: at the billing desk, not in the consulting room. Hotels: at checkout, never at check-in.</p>

<h2>2. Put a QR code where their eyes already are</h2>
<p>A printed QR standee on the counter removes the search step entirely. The customer scans, the review page opens on the right business, and they are typing within five seconds instead of ninety. In practice this one change moves a shop from two or three reviews a month to twenty or thirty.</p>
<p>Placement matters more than design. The code has to be at eye level where the person is already looking while they wait — the billing counter, the table, the mirror, the reception desk. A beautiful standee on a shelf behind you collects dust.</p>

<h2>3. Train one person to ask, every time</h2>
<p>Reviews collapse the moment asking becomes optional. Pick the person who handles billing and make the sentence part of the transaction, the same way "card or cash" is. One line is enough: "If you had a good experience, would you scan this? It takes ten seconds and it genuinely helps us."</p>
<p>Owners consistently underestimate this. A counter person who asks every customer will out-produce every clever marketing idea you have.</p>

<h2>4. Send the link on WhatsApp the same day</h2>
<p>For businesses where the customer does not stand at a counter — home service, delivery, repairs, consultants — the equivalent is a WhatsApp message sent within a few hours, with the direct review link and one sentence. Not a template blast. One line, from the person who did the work.</p>
<p>Send it the same day. The response rate on a review request falls off a cliff after about twenty-four hours.</p>

<h2>5. Stop asking unhappy customers for a public review</h2>
<p>This is where most owners get it backwards. Asking <em>everyone</em> for a public review means you are also inviting the annoyed ones, and an annoyed customer is far more motivated to type than a satisfied one. Your average falls while your count rises.</p>
<p>The fix is to find out how they felt first. Ask for a star rating privately; send the people who are happy to Google, and route the people who are not to a private message that reaches you instead. They get heard, you get a chance to fix it, and the complaint does not become a permanent one-star on your profile. This is exactly what a review-gating system does, and it is the difference between a 4.8 average and a 3.9.</p>
<p>One caution, because it matters: gating means choosing <em>who you ask</em>, which is allowed. It does not mean writing reviews for people or paying for them, which is not. More on that below.</p>

<h2>6. Reply to every review you already have</h2>
<p>Replies are public. A prospective customer reading your profile sees whether the owner engages, and Google's own guidance says responding to reviews is a positive signal. Just as importantly, a reply often turns a three-star reviewer into someone who edits their review upward — that happens far more often than owners expect.</p>
<p>Keep replies short, specific and never defensive. Name the thing they mentioned. "Thank you — glad the room was ready early" beats a paragraph of corporate thanks.</p>

<h2>7. Make sure the profile is actually findable</h2>
<p>If your Google Business Profile has the wrong category, no photos and an address that does not match your signboard, you will lose reviews simply because customers cannot confirm they have found the right business. Fix the basics before optimising anything clever: correct category, real photos, accurate hours, a phone number that rings.</p>

<h2>8. Count it weekly</h2>
<p>What gets counted gets asked for. Write the review count on a whiteboard in the back and update it every Monday. Staff who can see the number move will keep asking; staff who cannot, stop within a fortnight.</p>

<h2>9. Never buy reviews</h2>
<p>Bought reviews come from accounts with no history, posting from the wrong city, in bursts. Google's filters are built specifically to find exactly that pattern, and the penalty is not the loss of the fake reviews — it is the loss of the profile, taking the genuine reviews with it. Years of real reputation, gone for a few hundred rupees of fake ones.</p>

<h2>A realistic timeline</h2>
<p>With a QR code on the counter and one person asking consistently, a typical small business sees the first new reviews within days and settles at somewhere between fifteen and forty a month depending on footfall. You will not get three hundred reviews in a week, and any service that promises that is selling you the thing that gets profiles suspended.</p>
HTML,
    'faqs' => [
        ['q' => 'How many Google reviews does a small business need?', 'a' => 'Enough to beat the shops next to you in the same search. Check the three competitors who appear above you on Google Maps, note their counts, and treat the highest as your target. For most local businesses that is somewhere between fifty and two hundred.'],
        ['q' => 'Is it legal to ask customers for Google reviews?', 'a' => 'Yes. Google explicitly allows you to ask customers for reviews. What is not allowed is offering money, discounts or gifts in exchange for a review, writing reviews yourself, or buying them.'],
        ['q' => 'Can I offer a discount for a Google review?', 'a' => 'No. Incentivised reviews violate Google\'s policy, and reviews obtained that way can be removed along with action against the profile. You may ask freely; you may not pay.'],
        ['q' => 'Why did my Google reviews disappear?', 'a' => 'Usually Google\'s spam filter. It removes reviews that arrive in sudden bursts, come from accounts with no other activity, or are posted from a location far from the business. Reviews collected steadily from real customers on their own phones are rarely affected.'],
        ['q' => 'How long does a Google review take to appear?', 'a' => 'Often within minutes, sometimes a few hours. If a review has not appeared after two or three days, it was most likely filtered.'],
    ],
    'related' => ['google-review-qr-code', 'how-to-ask-customers-for-reviews', 'fake-google-reviews-risk'],
],

'google-review-qr-code' => [
    'title' => 'Google Review QR Code: How to Create One and Where to Put It',
    'meta_title' => 'Google Review QR Code — How to Create One for Your Shop',
    'description' => 'Make a QR code that opens your Google review page directly, print it at the right size, and place it where customers will actually scan it.',
    'updated' => '2026-12-21',
    'read_minutes' => 6,
    'intro' => 'A review QR code works because it deletes the hardest part of leaving a review: finding your business on Google. Done properly, the customer scans and is typing within five seconds.',
    'body' => <<<'HTML'
<h2>What a review QR code actually does</h2>
<p>It encodes your Google review link. When a phone camera reads it, the browser opens Google's write-a-review box already pointed at your business, with the star row ready. No search, no choosing between three shops with similar names, no scrolling.</p>
<p>That is the entire mechanism, and it is enough to multiply a shop's review count several times over, because the drop-off between "willing to leave a review" and "actually left one" is almost entirely search friction.</p>

<h2>Step 1 — get your review link</h2>
<p>Sign in to your Google Business Profile, open the business, and look for the <strong>Ask for reviews</strong> option. Google gives you a short link that points directly at the review box. Copy it exactly.</p>
<p>If you cannot find it, search Google Maps for your business, open the listing, tap Share, and copy the link — then confirm it opens the review box and not just the listing. The two are different, and encoding the wrong one costs you most of the benefit, because the customer still has to hunt for the star row.</p>

<h2>Step 2 — turn the link into a QR code</h2>
<p>Any QR generator will encode a URL. Three things matter more than which one you pick:</p>
<ul>
  <li><strong>Error correction.</strong> Use level H if offered. A printed code gets smudged, scratched and partly covered by a thumb; high error correction keeps it readable anyway.</li>
  <li><strong>No expiry.</strong> Avoid free generators that create a tracking redirect which stops working when a trial ends. If the middle link dies, every standee you printed becomes a dead end. Encode your review link directly, or use a system that owns its own redirect.</li>
  <li><strong>Vector output.</strong> An SVG or PDF scales to any standee size without the edges going fuzzy. A small PNG stretched to A5 often will not scan.</li>
</ul>

<h2>Step 3 — print it at a size that scans</h2>
<p>The working rule is that the code should be at least one tenth the distance it is scanned from. A code on a billing counter, scanned at arm's length, needs to be about 3 cm across at minimum — 4 to 5 cm is comfortable. A code on a wall behind the counter, scanned from two metres, needs to be about 20 cm.</p>
<p>Leave white space around it. The quiet zone — the blank margin — is part of the code, and designs that crop right up to the edge of the pattern fail to scan on older phones.</p>

<h2>Step 4 — put it where the eyes already are</h2>
<p>This decides whether the code works. Place it where the customer is already looking while they are standing still and holding their phone:</p>
<ul>
  <li><strong>Shops and restaurants:</strong> on the billing counter, facing the customer. On tables, next to the menu stand.</li>
  <li><strong>Salons:</strong> on the mirror shelf, at seated eye level.</li>
  <li><strong>Clinics:</strong> at the billing or pharmacy window, not in the waiting area where nobody has been served yet.</li>
  <li><strong>Hotels:</strong> at the checkout desk and in the room folder.</li>
  <li><strong>Home service and delivery:</strong> on the invoice or receipt, plus a WhatsApp message the same day.</li>
</ul>
<p>Do not put it on the door, on the outside of the shop, or anywhere a person passes while walking. Scanning requires standing still.</p>

<h2>Step 5 — add one line of text</h2>
<p>A bare code gets ignored. Tell the customer what happens if they scan, in their language, in one short line: "Scan to rate us on Google — 10 seconds." A line in Gujarati or Hindi on the same standee measurably lifts scans in a local market.</p>

<h2>Test it before you print a hundred</h2>
<p>Scan the printed proof with at least one Android phone and one iPhone, under the lighting the standee will actually sit in. Check that it opens the review box, on the right business, for a person who is not signed in as you. Then print the rest.</p>

<h2>The part a plain QR code cannot do</h2>
<p>A plain code sends everyone to Google — including the customer who is about to leave a one-star. If you would rather hear that complaint privately and send only the satisfied customers to Google, the code needs to point at a page that asks for the rating first and then routes accordingly. That is the difference between a static QR code and a review system, and it is the reason a shop's average can climb while its count climbs too.</p>
HTML,
    'faqs' => [
        ['q' => 'Do Google review QR codes expire?', 'a' => 'A code encoding your Google review link directly does not expire. Codes made on free "dynamic QR" services often do, because they route through the provider\'s redirect and stop working when the trial or plan ends.'],
        ['q' => 'What size should a review QR code be printed?', 'a' => 'About one tenth of the scanning distance. Roughly 3 to 5 cm for a counter standee scanned at arm\'s length, and around 20 cm for a code on a wall read from two metres.'],
        ['q' => 'Can one QR code be used for two branches?', 'a' => 'No. Each branch has its own Google Business Profile and its own review link, so each needs its own code. Using one code for both sends every review to a single branch.'],
        ['q' => 'Why does my QR code open the listing instead of the review box?', 'a' => 'You encoded the Maps listing link rather than the review link. Get the link from the "Ask for reviews" option in your Google Business Profile instead.'],
    ],
    'related' => ['google-review-link', 'google-review-standee', 'how-to-get-more-google-reviews'],
],

'google-review-link' => [
    'title' => 'How to Find and Share Your Google Review Link',
    'meta_title' => 'How to Get Your Google Review Link (Direct Link to Review Box)',
    'description' => 'Find the direct link that opens your Google review box, check you have the right one, and share it on WhatsApp, bills and messages.',
    'updated' => '2026-12-21',
    'read_minutes' => 5,
    'intro' => 'There are two links people confuse: the one that opens your listing, and the one that opens the review box with the stars ready. Only the second one gets you reviews.',
    'body' => <<<'HTML'
<h2>The two links, and why the difference matters</h2>
<p>Your <strong>listing link</strong> opens your business on Google Maps. The customer still has to scroll past photos and hours, find the reviews section, and locate the star row. Several of them give up on the way.</p>
<p>Your <strong>review link</strong> opens the write-a-review box directly, stars first. The difference in completion rate between the two is large — large enough that sending the wrong link is the most common reason a review campaign quietly produces nothing.</p>

<h2>Getting the link from your Business Profile</h2>
<ol>
  <li>Sign in to the Google account that manages the business.</li>
  <li>Search for your business name on Google, or open the Google Business Profile manager.</li>
  <li>Find the <strong>Ask for reviews</strong> option in the profile controls.</li>
  <li>Copy the short link Google shows. That is your review link.</li>
</ol>
<p>Google has moved this control more than once, so if it is not where you expect, look for "Get more reviews" or a share icon within the review section of the profile.</p>

<h2>If you cannot sign in to the profile</h2>
<p>You can still build a working review link from the business's Place ID — the permanent identifier Google gives every listing. Find your Place ID using Google's own Place ID finder, then use it in Google's review URL format. Any system that generates review QR codes will do this step for you once you give it the Place ID.</p>
<p>It is worth claiming the profile anyway. Without it you cannot reply to reviews, fix your hours or report a false one.</p>

<h2>Check you have the right link</h2>
<p>Open it in a private or incognito window, on a phone, signed out of your owner account. You should land on the star row for your business, ready to tap. If you land on the listing, on a map, or on a different branch, the link is wrong.</p>
<p>Checking signed out matters: as the owner, Google sometimes shows you a different view than a customer gets, and it is easy to confirm a broken link as working.</p>

<h2>Where to share it</h2>
<ul>
  <li><strong>WhatsApp</strong> — the highest-response channel for Indian local business, sent the same day as the service, with one line of text and nothing else.</li>
  <li><strong>Printed bills and invoices</strong> — as a QR code rather than a typed URL. Nobody types a long link off a receipt.</li>
  <li><strong>SMS</strong> — for customers who do not use WhatsApp. Keep it under two lines.</li>
  <li><strong>Email signature</strong> — low yield, but free and permanent.</li>
  <li><strong>Google Business Profile posts</strong> — reaches people already looking at you.</li>
</ul>

<h2>Shortening the link</h2>
<p>Google's review links are long. Shortening them makes them usable in print and SMS, but use a shortener you control or a service that guarantees permanence. A shortened link that dies takes every printed bill and standee with it.</p>

<h2>One message that works</h2>
<p>Keep it human and short. Long, formal, obviously-templated requests get ignored:</p>
<blockquote>Thank you for visiting us today. If we did a good job, a quick Google review helps us a lot — it takes about ten seconds: [link]</blockquote>
<p>Send it once. A second reminder is acceptable after a few days; a third is a nuisance and costs you the customer.</p>
HTML,
    'faqs' => [
        ['q' => 'What is a Google Place ID?', 'a' => 'A permanent identifier Google assigns to each place on Maps. It does not change when your business name or address is edited, which is why review systems use it instead of the name.'],
        ['q' => 'Can I create a review link without owning the business profile?', 'a' => 'Yes, from the Place ID. But you should still claim the profile, because without it you cannot reply to reviews or correct your listing.'],
        ['q' => 'Why does my review link open a different branch?', 'a' => 'You copied the link while a nearby branch was selected, or the branches share a name and the Place ID belongs to the other one. Verify the Place ID for the specific branch.'],
        ['q' => 'Is it better to send the link or a QR code?', 'a' => 'A link for messages, a QR code for anything printed or placed on a counter. The deciding factor is whether the customer is holding their phone and looking at a screen or at paper.'],
    ],
    'related' => ['google-review-qr-code', 'how-to-ask-customers-for-reviews', 'google-reviews-not-showing'],
],

'google-review-standee' => [
    'title' => 'Google Review Standee: What It Is and Why Shops Use One',
    'meta_title' => 'Google Review Standee for Shops — Design, Size and Placement',
    'description' => 'What goes on a review standee, what size to print, where to place it on a counter, and the design mistakes that stop customers scanning.',
    'updated' => '2026-12-21',
    'read_minutes' => 5,
    'intro' => 'A standee is just a printed card that stands up on your counter with a review QR code on it. Simple object, but the details decide whether it earns twenty reviews a month or none.',
    'body' => <<<'HTML'
<h2>What a review standee is</h2>
<p>A small printed board — usually A5 or A6, on a tent fold or an acrylic stand — carrying your business name, a short instruction and a QR code that opens your Google review page. It sits on the billing counter facing the customer.</p>
<p>Its whole job is to be in front of someone during the twenty seconds they are standing still waiting for change or a bill.</p>

<h2>What goes on it</h2>
<ul>
  <li><strong>The QR code</strong>, 4 to 5 cm across, with clear white margin around it.</li>
  <li><strong>One instruction line</strong>, in the language your customers speak. "Scan to rate us on Google" and the same line in Gujarati or Hindi.</li>
  <li><strong>Your business name</strong>, so the customer knows the code belongs to you and not to a payment app.</li>
  <li><strong>A time promise</strong> — "10 seconds" — because the objection in the customer's head is that it will take long.</li>
  <li><strong>Google's name or star motif</strong>, so it reads instantly as a review request.</li>
</ul>
<p>Nothing else. Every extra element lowers scans. A standee is not a brochure.</p>

<h2>Size and material</h2>
<p>A5 on 300 gsm card in a tent fold is the usual choice: large enough to notice, small enough not to annoy the person running the counter. Acrylic stands last longer in food and salon environments where everything eventually gets wiped with a wet cloth.</p>
<p>Matte or lamination beats glossy. A glossy surface under a tube light throws a reflection straight across the code and phones fail to read it — this is the single most common reason a well-designed standee underperforms.</p>

<h2>Placement</h2>
<p>Facing the customer, at the point of payment, within arm's reach. Not facing the staff. Not on a shelf behind the counter. Not at the entrance.</p>
<p>If your counter is deep, move it to the customer's edge. A code more than about 60 cm away stops feeling like an invitation and starts being decoration.</p>

<h2>Mistakes that kill scans</h2>
<ul>
  <li><strong>Glossy lamination under direct light</strong> — reflections block the scan.</li>
  <li><strong>Code too small</strong> — under 3 cm fails on older phones.</li>
  <li><strong>No quiet zone</strong> — designs that crop to the edge of the pattern do not read.</li>
  <li><strong>English only</strong> in a market where customers read Gujarati or Hindi.</li>
  <li><strong>Staff never mentioning it</strong> — a standee alone gets scanned by maybe one customer in twenty. A standee plus one spoken sentence gets several times that.</li>
  <li><strong>Never checking it still works</strong> — if the link behind the code dies, the standee fails silently and you only find out months later.</li>
</ul>

<h2>How many to print</h2>
<p>One per billing point, plus one per table for restaurants, plus a spare. Standees get knocked over, soaked and taken home by children with impressive regularity.</p>

<h2>Standee versus card versus sticker</h2>
<p>A standee for counters. A sticker for glass doors and mirrors where nothing can stand. A card slipped into the bill folder for restaurants where the bill comes to the table. Most shops end up using two of the three.</p>
HTML,
    'faqs' => [
        ['q' => 'What size should a Google review standee be?', 'a' => 'A5 is the common choice for a billing counter, with the QR code itself 4 to 5 cm across. A6 works where counter space is tight.'],
        ['q' => 'Should the standee be glossy or matte?', 'a' => 'Matte. Glossy lamination reflects overhead tube lights across the code and phones then fail to read it.'],
        ['q' => 'Do customers actually scan standees?', 'a' => 'Far more when staff mention it. A standee sitting silently gets scanned by a small fraction of customers; a standee plus one spoken sentence at billing gets several times as many.'],
        ['q' => 'Where should I place the standee?', 'a' => 'On the billing counter, facing the customer, within arm\'s reach — wherever they stand still while paying.'],
    ],
    'related' => ['google-review-qr-code', 'how-to-ask-customers-for-reviews', 'how-to-get-more-google-reviews'],
],

'how-to-ask-customers-for-reviews' => [
    'title' => 'How to Ask Customers for a Google Review',
    'meta_title' => 'How to Ask Customers for a Google Review (Scripts That Work)',
    'description' => 'When to ask, the exact words to use at a counter and on WhatsApp, and the three mistakes that make customers say yes and then never do it.',
    'updated' => '2026-12-21',
    'read_minutes' => 6,
    'intro' => 'Most owners ask apologetically, at the wrong moment, in too many words. Fix those three things and the same customers start saying yes.',
    'body' => <<<'HTML'
<h2>The moment decides more than the words</h2>
<p>Ask while the customer is standing still, holding their phone, and the service is fresh. In practice that is the payment moment and almost nothing else. Before the service they have nothing to say; after they have left, they have moved on.</p>
<p>The one exception is work with a visible result — a repair that worked, a room that was ready early, a treatment that helped. Ask right at the moment the customer notices it.</p>

<h2>Counter script</h2>
<blockquote>"Thank you! If you had a good experience, would you mind scanning this? It takes about ten seconds and it really helps us."</blockquote>
<p>Why it works: it thanks first, it is conditional on them being happy so it does not feel like pressure, it names the time cost, and it says it helps <em>us</em> — a small local business — rather than talking about marketing.</p>

<h2>WhatsApp script</h2>
<blockquote>"Hi [name], thank you for choosing us today. If we did a good job, a quick Google review helps us a lot — takes about ten seconds: [link]"</blockquote>
<p>Send it the same day. Send it once. Use their name. Never send a formatted template with a logo and a header — it reads as a bulk message and gets ignored.</p>

<h2>Three mistakes</h2>
<h3>Apologising</h3>
<p>"Sorry to bother you, I know you're busy, but if you possibly have a moment…" teaches the customer that the request is an imposition, and they agree with you. Ask plainly. You provided a service; asking for feedback is normal.</p>

<h3>Asking everybody for a public review</h3>
<p>An unhappy customer who is handed a direct Google link is far more motivated to type than a happy one. Find out how they felt first — ask for a star rating privately, send the happy ones to Google, and route the unhappy ones to a private message that reaches you. You hear the complaint, they feel heard, and it does not become a permanent one-star.</p>

<h3>Offering something in return</h3>
<p>A discount for a review violates Google's policy and the reviews can be removed along with action against your profile. There is no safe version of this. Ask freely; never pay.</p>

<h2>Handling "I'll do it later"</h2>
<p>They will not. Nothing rude is required — just remove the later: "No problem — it's just this one scan if you get a second." If they still say later, let it go. One pleasant ask per customer is the limit.</p>

<h2>Getting staff to ask every time</h2>
<p>Make it part of the transaction script, not an extra task. Whoever says "card or cash" says the review line too. Put the count on a board and update it weekly so the team can see the number move — asking collapses within a fortnight when nobody is counting.</p>
<p>Never set per-staff review targets with money attached. That is how businesses end up with fake reviews written by their own employees, and that is how profiles get suspended.</p>

<h2>What a good response rate looks like</h2>
<p>Roughly one in four to one in three asked customers will leave a review when scanning takes seconds and someone asks out loud. If you are below one in ten, the problem is almost always the moment or the friction, not the words.</p>
HTML,
    'faqs' => [
        ['q' => 'When is the best time to ask for a review?', 'a' => 'At payment, while the customer is still at the counter with their phone in hand. Response rates fall sharply once they have left.'],
        ['q' => 'Can I offer a discount for a Google review?', 'a' => 'No. Incentivised reviews breach Google\'s policy and can be removed along with action against your profile.'],
        ['q' => 'How many times can I ask the same customer?', 'a' => 'Once in person, and at most one follow-up message a few days later. Beyond that it costs you the customer.'],
        ['q' => 'Should I ask unhappy customers for a review?', 'a' => 'Not for a public one. Ask for their rating privately and route unhappy feedback to yourself so you can fix it, instead of inviting a permanent one-star.'],
    ],
    'related' => ['how-to-get-more-google-reviews', 'google-review-link', 'remove-negative-google-review'],
],

'remove-negative-google-review' => [
    'title' => 'Negative Google Review: What You Can and Cannot Remove',
    'meta_title' => 'How to Remove a Negative Google Review (And When You Cannot)',
    'description' => 'Which negative reviews Google will actually take down, how to report one, and what to do about the majority that will stay up.',
    'updated' => '2026-12-21',
    'read_minutes' => 6,
    'intro' => 'Start with the hard part: a negative review that is simply someone\'s honest bad opinion will not be removed, no matter how unfair it feels. What you can remove is a narrower category — and what you do about the rest matters more.',
    'body' => <<<'HTML'
<h2>What Google will remove</h2>
<p>Google removes reviews that break its content policies, not reviews that are harsh. In practice the removable categories are:</p>
<ul>
  <li><strong>Spam and fake content</strong> — posted by someone who was never a customer, or posted repeatedly to manipulate your rating.</li>
  <li><strong>Off-topic</strong> — about politics, a personal grievance with a staff member's private life, or a different business entirely.</li>
  <li><strong>Harassment, hate speech or obscenity.</strong></li>
  <li><strong>Personal information</strong> — a review that publishes someone's phone number, address or other private details.</li>
  <li><strong>Conflict of interest</strong> — a review from a competitor, a former employee, or someone paid to post it.</li>
  <li><strong>Wrong business</strong> — plainly describes a different shop, often one with a similar name.</li>
</ul>

<h2>What Google will not remove</h2>
<ul>
  <li>A one-star with no text. Harsh, but permitted.</li>
  <li>A review you believe is exaggerated or unfair.</li>
  <li>A review about a genuine incident you have since fixed.</li>
  <li>A review from someone who did visit but was not technically a paying customer.</li>
  <li>A review that is costing you business. Commercial harm is not a removal ground.</li>
</ul>
<p>Most negative reviews fall in this list. Planning around that is more productive than fighting it.</p>

<h2>How to report one</h2>
<ol>
  <li>Open your Google Business Profile and find the review.</li>
  <li>Use the three-dot menu on the review and choose to report it.</li>
  <li>Pick the policy it violates — pick the one that genuinely fits, not the nearest available.</li>
  <li>Submit, and expect several days. Many reports are rejected automatically.</li>
  <li>If rejected and you are confident it breaches policy, escalate through Google Business Profile support with specifics: dates, why the person was never a customer, evidence of a competitor link.</li>
</ol>
<p>Report once per review and state the policy clearly. Repeated reports of the same review do not improve the odds.</p>

<h2>Reply first — before you report</h2>
<p>Your reply is read by every future customer looking at that review, and it will be there long after the report is decided. A good reply does more for your reputation than a removal would.</p>
<p>What works: thank them, acknowledge the specific issue, say what you have changed, offer to continue offline. Keep it to three sentences. Never argue facts in public, never mention what they spent, never imply they are lying — a defensive reply does more damage than the review.</p>
<blockquote>"Thank you for telling us — the wait that evening was not acceptable and we have added a second person at the counter on weekends. Please call us on [number]; we would like to make it right."</blockquote>

<h2>The real answer: dilution</h2>
<p>One one-star among twelve reviews takes you to roughly 3.9. The same one-star among two hundred reviews barely moves the number. Businesses that collect reviews steadily are effectively immune to the occasional bad one; businesses that collect none are at the mercy of every angry customer.</p>
<p>This is the practical case for collecting reviews continuously rather than in bursts when someone complains. It is also why routing unhappy customers to a private channel before they reach Google matters — the complaint you hear directly is one you can fix, rather than one that sits on your profile for years.</p>

<h2>Fake review attacks</h2>
<p>If several one-stars arrive within a short window from accounts with no history, document it — screenshots with dates and profile names — report each one as spam, and raise it with Google Business Profile support as a coordinated attack rather than as separate reviews. Google's filters catch many of these on their own, so give it a few days before concluding they are permanent.</p>
HTML,
    'faqs' => [
        ['q' => 'Can I delete a Google review myself?', 'a' => 'No. Only the person who wrote it can delete it, or Google can remove it for breaching policy. Business owners cannot delete reviews on their own profile.'],
        ['q' => 'How long does Google take to remove a reported review?', 'a' => 'Typically a few days, sometimes longer. Many reports are rejected automatically, and you can escalate to Google Business Profile support if you are confident of a policy breach.'],
        ['q' => 'Can I sue someone for a bad Google review?', 'a' => 'An honest opinion is generally not actionable. A false statement of fact may be, but legal action is slow, expensive and frequently draws far more attention to the review than it had. Take advice before going down that road.'],
        ['q' => 'Does replying to a negative review help?', 'a' => 'Yes — more than most owners expect. The reply is read by future customers, and reviewers sometimes revise their rating after a good one.'],
    ],
    'related' => ['how-to-get-more-google-reviews', 'fake-google-reviews-risk', 'why-google-reviews-matter'],
],

'google-reviews-not-showing' => [
    'title' => 'Google Review Not Showing? Reasons and Fixes',
    'meta_title' => 'Google Review Not Showing Up — 8 Reasons and How to Fix It',
    'description' => 'A customer left a review and it is not on your profile. Here is what causes that, which causes you can fix, and which you cannot.',
    'updated' => '2026-12-21',
    'read_minutes' => 5,
    'intro' => 'A customer swears they left you a review. It is not there. Nine times out of ten it is one of the reasons below, and most of them are preventable.',
    'body' => <<<'HTML'
<h2>1. The spam filter caught it</h2>
<p>By far the most common cause. Google's automated filter removes reviews it judges unnatural, and it does so silently — the reviewer still sees their own review when signed in, which is why customers insist they posted it.</p>
<p>Patterns that trigger it: many reviews arriving in a short burst, reviews from accounts with no other activity, several reviews from the same device or network, and reviews posted far from the business location.</p>
<p><strong>Fix:</strong> collect steadily rather than in bursts, and always on the customer's own phone and account. Never post on a customer's behalf and never use a shop tablet for everyone.</p>

<h2>2. It was posted on the wrong listing</h2>
<p>If your business has a duplicate listing, or there is a similarly named business nearby, the review may be sitting on the other profile.</p>
<p><strong>Fix:</strong> search your name on Maps and look for duplicates. Report duplicates through your Business Profile so Google merges them.</p>

<h2>3. The reviewer's account is too new or empty</h2>
<p>An account created minutes before the review, with no name, no photo and no history, looks exactly like a fake one to the filter.</p>
<p><strong>Fix:</strong> nothing you can do directly, beyond asking real customers on their real accounts.</p>

<h2>4. It contains a link, a phone number or banned words</h2>
<p>Reviews with URLs, phone numbers or profanity are frequently filtered automatically.</p>

<h2>5. It is simply delayed</h2>
<p>Most reviews appear within minutes, but a few hours is normal. Wait two or three days before concluding it was filtered.</p>

<h2>6. The customer used a shop device or your WiFi</h2>
<p>Several reviews from one device or one IP address look coordinated. This is the trap behind "let me do it for you on the shop tablet" — those reviews get filtered in batches, which is why a day of enthusiastic collecting sometimes produces nothing at all.</p>
<p><strong>Fix:</strong> every review on the customer's own phone, on mobile data where possible.</p>

<h2>7. The business profile is suspended or unverified</h2>
<p>A suspended profile does not display reviews. If reviews vanished all at once rather than one at a time, check the profile's status in Google Business Profile — this is the usual cause.</p>

<h2>8. The reviewer deleted it</h2>
<p>Sometimes they did leave it, then removed it — often after an argument, sometimes by accident while editing.</p>

<h2>When reviews disappear in bulk</h2>
<p>A sudden drop of many reviews at once is usually one of three things: a profile suspension, a merge of duplicate listings, or a filter sweep after a burst of reviews that looked bought. The first two are fixable through support. The third is a warning about how the reviews were collected.</p>

<h2>Preventing it</h2>
<ul>
  <li>Collect a steady trickle, not bursts before an inspection or a sale.</li>
  <li>Always the customer's own phone and account.</li>
  <li>Never your shop WiFi for a queue of reviewers.</li>
  <li>Never write the text for them.</li>
  <li>Never buy reviews — the sweep takes genuine ones with it.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'Why did my Google reviews suddenly disappear?', 'a' => 'Usually a profile suspension, a merge of duplicate listings, or a spam-filter sweep following a burst of reviews that looked inorganic. Check your profile status first.'],
        ['q' => 'How long should a Google review take to show?', 'a' => 'Often minutes, sometimes a few hours. If it has not appeared in two or three days it was most likely filtered.'],
        ['q' => 'Can I get a filtered review restored?', 'a' => 'Rarely. You can contact Google Business Profile support, but filtered reviews are seldom reinstated. Preventing the pattern is more effective than appealing.'],
        ['q' => 'Does using shop WiFi affect reviews?', 'a' => 'It can. Several reviews from one network or device look coordinated to the filter and are often removed together.'],
    ],
    'related' => ['fake-google-reviews-risk', 'how-to-get-more-google-reviews', 'google-business-profile-optimization'],
],

'google-business-profile-optimization' => [
    'title' => 'Google Business Profile Optimisation Checklist',
    'meta_title' => 'Google Business Profile Optimisation Checklist for Local Shops',
    'description' => 'The profile fields that actually affect whether you appear in local search, in the order worth fixing them.',
    'updated' => '2026-12-21',
    'read_minutes' => 7,
    'intro' => 'Reviews lift a profile that is otherwise correct. If the category is wrong or the address does not match your signboard, reviews will not save you. Fix these first.',
    'body' => <<<'HTML'
<h2>1. Claim and verify the profile</h2>
<p>An unclaimed profile cannot be corrected, cannot reply to reviews and cannot report a false one. If someone else has claimed yours — a former agency or employee is the usual culprit — use Google's request-access process.</p>

<h2>2. Get the primary category right</h2>
<p>This is the highest-impact single field on the whole profile. Your primary category largely determines which searches you are eligible to appear in at all. "Restaurant" and "Gujarati restaurant" surface for different queries.</p>
<p>Pick the most specific category that genuinely describes your main business, then add secondary categories for real services you provide. Do not stuff categories you do not actually serve — it dilutes relevance and can get the profile flagged.</p>

<h2>3. Match name, address and phone everywhere</h2>
<p>Your business name on Google should match your signboard and your other listings exactly. Do not append keywords — "Krishna Hotel Best Cheap Rooms Surat" violates Google's naming policy and is a common suspension cause.</p>
<p>The same name, address and phone number should appear identically on your website, your Facebook page and any directory you are listed in. Inconsistency is a genuine ranking drag.</p>

<h2>4. Add real photos, and keep adding them</h2>
<p>Profiles with photos get meaningfully more clicks and direction requests. Add the storefront as it looks from the street, the interior, your staff, and your actual products or dishes.</p>
<p>Avoid stock images entirely. Customers use photos to confirm they have found the right place, and a generic image does the opposite. Add a few new ones monthly — freshness is a signal.</p>

<h2>5. Fill hours, including holidays</h2>
<p>Wrong hours produce the worst kind of one-star: the customer who drove to a closed shop. Set special hours for festivals in advance — Diwali, Uttarayan, local holidays. This costs ten minutes once a year and prevents a predictable category of complaint.</p>

<h2>6. Write the description for a human</h2>
<p>750 characters. Say what you do, who for, where, and what is distinctive. Keyword stuffing does not help ranking here and reads badly to the customer, who is the actual audience.</p>

<h2>7. List services and products</h2>
<p>These fields are indexed and let you surface for specific searches without touching your category. A clinic listing individual treatments, or a shop listing brands it stocks, becomes eligible for far more queries.</p>

<h2>8. Turn on messaging — only if you will answer</h2>
<p>Messaging converts well, but a slow response is worse than none. Enable it only if someone genuinely watches it during business hours.</p>

<h2>9. Post occasionally</h2>
<p>Google Posts appear on your profile and show the business is active. Offers, new products, festival hours. Once or twice a month is enough; posting daily is not rewarded.</p>

<h2>10. Then reviews</h2>
<p>With the fundamentals correct, reviews become the main lever on both ranking and conversion. Count, recency, rating and your replies all contribute. A steady flow beats a large one-off batch, which looks inorganic and risks the filter.</p>

<h2>11. Answer the Q&amp;A section</h2>
<p>Anyone can post a question on your profile, and anyone can answer — including people who do not know your business. Seed it with the questions you actually get asked, answer them yourself, and check it monthly for wrong answers from strangers.</p>

<h2>What does not work</h2>
<ul>
  <li>Keywords in the business name — a suspension risk, not a ranking trick.</li>
  <li>Fake addresses or virtual offices to appear in more areas.</li>
  <li>Multiple listings for one location.</li>
  <li>Bought reviews.</li>
</ul>
<p>Each of these is a well-known suspension cause, and a suspended profile takes your genuine reviews with it.</p>
HTML,
    'faqs' => [
        ['q' => 'How do I rank higher on Google Maps?', 'a' => 'Relevance, distance and prominence. You cannot change distance, so work on relevance — correct primary category, services, description — and prominence, which is largely reviews, consistent listings and an active profile.'],
        ['q' => 'Can I put keywords in my business name on Google?', 'a' => 'No. The name must match your real-world signage. Adding keywords breaches Google\'s naming policy and is a frequent suspension cause.'],
        ['q' => 'How often should I post on Google Business Profile?', 'a' => 'Once or twice a month is sufficient. Posting daily brings no additional benefit.'],
        ['q' => 'Does a website help my Google Business Profile?', 'a' => 'Yes. A real website with matching name, address and phone number supports the profile and gives Google more to verify you against.'],
    ],
    'related' => ['why-google-reviews-matter', 'how-to-get-more-google-reviews', 'google-reviews-not-showing'],
],

'why-google-reviews-matter' => [
    'title' => 'Why Google Reviews Decide Who Walks Into Your Shop',
    'meta_title' => 'Why Google Reviews Matter for Local Business in India',
    'description' => 'What reviews actually change — ranking on Maps, click-through, and the decision a customer makes in four seconds while comparing you with the shop next door.',
    'updated' => '2026-12-21',
    'read_minutes' => 5,
    'intro' => 'Customers no longer ask a neighbour which shop is good. They search, glance at three results, and pick. Your reviews are what they are glancing at.',
    'body' => <<<'HTML'
<h2>The four-second decision</h2>
<p>Someone searches "best salon near me". Google shows three businesses. The customer looks at the star rating, the number of reviews, and the photo, and taps one. That is the entire decision, and it happens in a few seconds.</p>
<p>Two things are being judged. The rating tells them how good you are. The <em>count</em> tells them whether to believe the rating. A 5.0 from four people reads as friends and family. A 4.6 from three hundred reads as true. Shops chasing a perfect average with few reviews are optimising the wrong number.</p>

<h2>Reviews affect whether you appear at all</h2>
<p>Google's local ranking rests on relevance, distance and prominence. Prominence is where reviews live — quantity, rating and recency all feed it. Between two equally close and equally relevant shops, the one with more and fresher reviews generally appears higher.</p>
<p>That compounds: higher position means more views, which means more customers, which means more reviews. The gap between the shop at the top of the local pack and the one on page two widens on its own over time.</p>

<h2>Recency is its own signal</h2>
<p>Two hundred reviews that all stopped two years ago reads as a business that has declined, both to customers and in the ranking. Thirty reviews from the last three months reads as a business people are visiting right now. A steady trickle beats a large historical pile.</p>

<h2>What reviews are worth in money</h2>
<p>Work it through with your own numbers rather than taking a statistic on faith. Count how many people find you through Google in a month, estimate what a customer is worth to you, and ask what a one-position improvement in the local pack would do to that first number. For most local businesses the answer is uncomfortable — it is usually the largest single source of new customers, and it is the one they spend the least attention on.</p>

<h2>Reviews that mention what you do</h2>
<p>A review saying "best Gujarati thali in the area" contains words customers search for. Reviews mentioning specific dishes, treatments or services help you surface for those searches in a way your own description cannot, because it comes from a customer rather than from you.</p>
<p>You cannot script this — scripted reviews get filtered and breach policy. But asking a customer what specifically they liked, before they write, often produces a review with the specifics in it.</p>

<h2>Replies are read by future customers</h2>
<p>Your replies are public and permanent. A prospective customer reading a complaint also reads your answer, and a calm, specific reply often does more for them than the complaint does against you. An absent or defensive reply does the opposite.</p>

<h2>The competitor problem</h2>
<p>If the shop next door has 300 reviews and you have 12, you are not competing on quality — the customer never gets as far as judging quality. This is the practical reason to start collecting reviews systematically rather than hoping they arrive: the gap does not close on its own, and every month it widens.</p>
HTML,
    'faqs' => [
        ['q' => 'Do Google reviews affect ranking?', 'a' => 'Yes. Reviews feed prominence, one of the three factors in Google\'s local ranking, alongside relevance and distance.'],
        ['q' => 'Is a 5.0 rating better than a 4.6?', 'a' => 'Not necessarily. A 5.0 from a handful of reviews reads as friends and family; a 4.6 from hundreds reads as genuine. Count and credibility matter alongside the average.'],
        ['q' => 'How recent do reviews need to be?', 'a' => 'Recent enough to show the business is active. A steady flow over months beats a large batch collected once and then stopped.'],
        ['q' => 'How many reviews do I need to compete?', 'a' => 'Look at the three competitors ranking above you on Maps and treat the highest count as your target.'],
    ],
    'related' => ['how-to-get-more-google-reviews', 'google-business-profile-optimization', 'remove-negative-google-review'],
],

'fake-google-reviews-risk' => [
    'title' => 'Why Buying Fake Google Reviews Costs You the Profile',
    'meta_title' => 'Fake Google Reviews — Why Buying Them Is a Bad Trade',
    'description' => 'How Google detects bought reviews, what actually happens to the profile, and the legitimate alternatives that produce the same numbers slower.',
    'updated' => '2026-12-21',
    'read_minutes' => 5,
    'intro' => 'The offer is tempting: a hundred five-star reviews for a few thousand rupees, delivered this week. Here is what you are actually buying.',
    'body' => <<<'HTML'
<h2>How detection works</h2>
<p>Google is not reading the reviews to judge whether they sound sincere. It is looking at patterns around them, and bought reviews produce an obvious one:</p>
<ul>
  <li><strong>Burst timing</strong> — forty reviews in three days for a shop that previously got two a month.</li>
  <li><strong>Account history</strong> — reviewer accounts with no photo, no other reviews, created recently.</li>
  <li><strong>Geography</strong> — reviews for a Surat shop posted from accounts that have only ever reviewed places in another state.</li>
  <li><strong>Shared infrastructure</strong> — many reviews from the same device fingerprints or IP ranges.</li>
  <li><strong>Reviewer overlap</strong> — the same set of accounts reviewing the same set of unrelated businesses, which is how an entire review-selling network gets mapped at once.</li>
</ul>
<p>That last point is why these services get caught eventually even when an individual purchase looks clean. The seller's whole customer list gets identified together.</p>

<h2>What actually happens</h2>
<p>The mild outcome is that the bought reviews are removed and you have lost your money. The serious outcome is a profile suspension, which removes your listing from Search and Maps entirely — and takes your genuine reviews with it. Reinstatement is slow and not guaranteed.</p>
<p>There is also a legal dimension. India's consumer protection framework treats fake reviews as an unfair trade practice, and platforms have faced regulatory pressure to act on them.</p>

<h2>The quiet damage</h2>
<p>Bought reviews are generic — "good service, nice staff" with no specifics — because the writer was never there. Customers notice. A profile with forty vague five-stars and no detail reads as bought to an ordinary reader, which costs you exactly the trust you were trying to buy.</p>
<p>They also hide your real problems. If the genuine complaint is that the wait is too long, burying it under fake praise means you never fix it.</p>

<h2>Variants that are also against policy</h2>
<ul>
  <li><strong>Review exchanges</strong> with other businesses — conflict of interest.</li>
  <li><strong>Staff reviewing their own employer</strong> — conflict of interest.</li>
  <li><strong>Discounts or gifts for reviews</strong> — incentivised, removable.</li>
  <li><strong>Writing the text and having customers paste it</strong> — misrepresentation, and the duplicate text is trivially detected.</li>
  <li><strong>Collecting reviews on a shop tablet</strong> — not malicious, but produces the same device pattern as a bought batch and gets filtered the same way.</li>
</ul>

<h2>What is allowed</h2>
<p>Asking is allowed, and it is allowed enthusiastically. You may ask every customer, put a QR code on the counter, send a WhatsApp link, print it on the bill, and train staff to ask at billing. You may also choose <em>which</em> customers you ask for a public review — asking for a private rating first, and sending only the satisfied ones to Google, is a selection decision, not a fabrication.</p>
<p>What you may not do is create, buy or pay for reviews. The line is between asking and manufacturing.</p>

<h2>The honest comparison</h2>
<p>Bought: a hundred reviews this week, removed within months, profile at risk, money gone. Earned: fifteen to forty a month for a shop with decent footfall, permanent, safe, and they mention real things customers actually searched for. Within a few months the legitimate route is ahead — and it is still there a year later.</p>
HTML,
    'faqs' => [
        ['q' => 'Can Google detect fake reviews?', 'a' => 'Yes, mainly through patterns — burst timing, empty reviewer accounts, mismatched geography, shared devices and overlapping reviewer sets across unrelated businesses.'],
        ['q' => 'What happens if you buy Google reviews?', 'a' => 'At minimum the reviews are removed. At worst the profile is suspended, which removes your listing from Search and Maps and takes your genuine reviews with it.'],
        ['q' => 'Are fake reviews illegal in India?', 'a' => 'India\'s consumer protection framework treats fake reviews as an unfair trade practice, and there has been sustained regulatory pressure on platforms to act against them.'],
        ['q' => 'Is it against policy to ask only happy customers?', 'a' => 'No. Choosing whom to ask is permitted. Writing, buying or incentivising reviews is not.'],
    ],
    'related' => ['how-to-get-more-google-reviews', 'google-reviews-not-showing', 'remove-negative-google-review'],
],

];
