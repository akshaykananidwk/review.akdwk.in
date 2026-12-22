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
 * Industry landing pages.
 *
 * One page per business type the platform actually serves, matching the
 * categories in business_categories. These target the searches an owner
 * types when they have already decided they want reviews and are
 * looking for something built for their trade — "google review system
 * for restaurant", "review qr code for clinic".
 *
 * Each entry is written from the real differences between trades: when
 * the asking moment falls, where a standee can physically go, and what
 * the common complaint is. A restaurant and a hospital have almost
 * nothing in common operationally, and pages that pretend otherwise are
 * the thin doorway pages Google demotes.
 *
 * 'category' maps to business_categories.category_name where one
 * exists, so the sign-up link can preselect it.
 */

return [

'restaurant' => [
    'title' => 'Google Review System for Restaurants and Cafés',
    'meta_title' => 'Google Review QR Code for Restaurants — Table Standees & Bill Cards',
    'description' => 'Collect Google reviews from diners at the table, before they leave. Table standees, bill-folder cards and a rating step that keeps complaints off your profile.',
    'category' => 'Restaurant',
    'updated' => '2026-12-21',
    'hero' => 'Diners decide where to eat from three star ratings on a phone. Collect reviews at the table, while the meal is still on their mind.',
    'body' => <<<'HTML'
<h2>The asking moment in a restaurant is the bill, not the door</h2>
<p>A diner is seated, relaxed, phone on the table, waiting for the card machine or change. That is two or three minutes of stationary time with the meal fresh — the best review-collecting window any trade gets. Once they stand up, it is gone: they are gathering children, finding slippers, heading for the car.</p>
<p>Most restaurants waste it. The QR code is at the billing counter near the door, where the customer passes at walking speed, and the staff never mention it.</p>

<h2>Where the code actually goes</h2>
<ul>
  <li><strong>In the bill folder</strong> — the single highest-yield position. The customer opens it, the card is right there, and they are already looking.</li>
  <li><strong>Table standees</strong> — works during the wait for food as well as after the meal.</li>
  <li><strong>Billing counter</strong> — for takeaway and the customers who pay on the way out.</li>
  <li><strong>On the parcel bill</strong> — delivery and takeaway customers never see your counter at all.</li>
</ul>

<h2>The complaint restaurants get, and how to keep it private</h2>
<p>Food is subjective and service is visible, so restaurants attract more one-stars than most trades — a slow Saturday night, a dish that arrived cold, a table given away. Those are real and worth hearing, but they do not need to sit on your profile for three years.</p>
<p>Asking for a star rating first changes where that complaint lands. Diners who tap four or five stars go to Google. Diners who tap one, two or three are asked what went wrong, and that message reaches you instead — usually while they are still in the restaurant and you can fix it with a dessert and an apology. You hear more complaints this way, not fewer, which is the point.</p>

<h2>Reviews that mention your dishes</h2>
<p>A review saying "best Gujarati thali in the area" contains the words people search. Reviews naming specific dishes help you surface for those searches in a way your own menu page cannot, because it comes from a diner rather than from you. Asking "what did you like most?" before the customer writes tends to produce exactly that kind of review — without scripting it, which would get it filtered.</p>

<h2>Festival and weekend swings</h2>
<p>Restaurant footfall is not flat, and neither should your review collection be. A week of heavy covers over Diwali or a wedding season weekend produces far more reviews than a quiet Tuesday — which is fine, as long as it is your genuine footfall driving it. What gets filtered is a burst that does not match a real rush, like forty reviews collected on one shop tablet in an afternoon.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>A printed standee for every table and a card for every bill folder, with your restaurant name and a line in Gujarati.</li>
  <li>A rating step that routes happy diners to Google and unhappy ones to your phone.</li>
  <li>A daily count so you can see which shift is actually asking.</li>
  <li>Credits deducted only when a review is actually collected — no monthly fee for a quiet month.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'Where should a restaurant put the review QR code?', 'a' => 'In the bill folder first, then on table standees, then at the billing counter. The bill folder works best because the diner is seated, stationary and already looking at it.'],
        ['q' => 'How many reviews can a restaurant expect in a month?', 'a' => 'With table standees and staff mentioning it at billing, a busy restaurant typically collects between twenty and sixty a month. The deciding factor is whether staff ask, not the standee design.'],
        ['q' => 'Can we stop bad reviews from reaching Google?', 'a' => 'You cannot stop anyone posting directly to Google. What you can do is ask for a rating first and send only satisfied diners to Google, while unhappy ones reach you privately — so the complaint comes to you rather than onto your profile.'],
    ],
    'related' => ['hotel', 'salon', 'retail-shop'],
],

'hotel' => [
    'title' => 'Google Review System for Hotels and Guest Houses',
    'meta_title' => 'Google Review QR Code for Hotels — Checkout & In-Room Collection',
    'description' => 'Collect Google reviews at checkout and from the room, while the stay is still fresh. Rating-first routing keeps room complaints off your public profile.',
    'category' => 'Hotel',
    'updated' => '2026-12-21',
    'hero' => 'A hotel lives or dies on its rating. Collect reviews at checkout, when the guest is standing at your desk with the stay still in mind.',
    'body' => <<<'HTML'
<h2>Checkout, never check-in</h2>
<p>At check-in the guest has nothing to review — they have seen a lobby. At checkout they have slept in the bed, used the bathroom, eaten the breakfast and formed a complete opinion, and they are standing at your desk waiting for the bill to be settled. That is the window.</p>
<p>It is also short. Guests at checkout have a train or a car waiting, so the ask has to be one sentence and the scan has to be instant.</p>

<h2>Three places that work</h2>
<ul>
  <li><strong>The reception desk</strong>, facing the guest, at the settlement point.</li>
  <li><strong>The in-room folder</strong> or a bedside card — guests browse these in the evening with nothing else to do.</li>
  <li><strong>A WhatsApp message a few hours after checkout</strong>, for guests who left in a hurry. Same day; the response rate collapses the next morning.</li>
</ul>

<h2>Why hotels need the rating step more than most</h2>
<p>Hotel complaints are specific, permanent and expensive: a noisy air conditioner, a bathroom that was not cleaned, a booking that was not honoured. One detailed two-star about a dirty room is read by every prospective guest for years, and it is the kind of complaint that would have been fixed in ten minutes if someone had been told while the guest was still in the building.</p>
<p>A rating step gets you told. Guests who rate low are asked what went wrong and that reaches your front desk — often while they are still at the counter. Guests who rate high go to Google. The complaint becomes a fixable operational issue rather than a permanent public one.</p>

<h2>OTA ratings and Google are different battles</h2>
<p>Your ratings on booking platforms come from guests who booked there. Your Google rating is what someone sees when they search your hotel by name — including the guest who found you on an OTA and is now checking whether you are real. A strong Google profile converts the direct bookings you keep the full margin on, which makes it the more valuable of the two.</p>

<h2>Seasonality</h2>
<p>Wedding season, festival weeks and the pilgrimage calendar create genuine surges. Reviews following real occupancy are fine. What draws the filter is a burst that matches nothing — reviews collected on the reception computer for guests who never typed them.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>A reception standee and in-room cards carrying your hotel's name.</li>
  <li>A rating step that routes satisfied guests to Google and complaints to your front desk.</li>
  <li>WhatsApp follow-up for guests who checked out quickly.</li>
  <li>A daily report so you can see which shift is asking and which is not.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'When should a hotel ask for a review?', 'a' => 'At checkout, while the guest is settling the bill. Asking at check-in is pointless — they have only seen the lobby — and asking days later gets very low response.'],
        ['q' => 'Should hotels put review QR codes in rooms?', 'a' => 'Yes, in the room folder or on a bedside card. Guests browse these in the evening, and it catches those who leave too early for a conversation at the desk.'],
        ['q' => 'Do Google reviews matter if we are on booking platforms?', 'a' => 'Yes, and arguably more. Guests who found you on an OTA check your Google profile before booking, and a strong Google rating drives direct bookings where you keep the full margin.'],
    ],
    'related' => ['restaurant', 'hospital', 'salon'],
],

'hospital' => [
    'title' => 'Google Review System for Hospitals and Clinics',
    'meta_title' => 'Google Review QR Code for Clinics & Hospitals — Patient Feedback',
    'description' => 'Collect Google reviews from patients at the billing or pharmacy window, with a private route for clinical complaints and no patient details stored.',
    'category' => 'Hospital',
    'updated' => '2026-12-21',
    'hero' => 'Patients choose a clinic the way they choose a restaurant — by the rating. Collect reviews at billing, with complaints routed privately.',
    'body' => <<<'HTML'
<h2>Ask at billing, not in the consulting room</h2>
<p>Asking a patient for a review while they are with the doctor is uncomfortable for everyone and quietly coercive — the patient is in no position to say no. The billing or pharmacy window is the right place: the consultation is over, the patient is standing still, and the request carries no pressure.</p>
<p>The waiting area is worse than useless. Those patients have not been seen yet and have nothing to say.</p>

<h2>Complaints belong in your hands first</h2>
<p>Healthcare complaints are serious: a long wait, a rushed consultation, a billing dispute, a clinical outcome someone is unhappy about. A public one-star about any of these is read by every prospective patient, and most of them would have been better handled as a conversation.</p>
<p>Asking for a star rating first sends satisfied patients to Google and routes everyone else to a private message that reaches your administrator. You find out that Tuesday evenings run ninety minutes late, in time to fix it — rather than reading about it on your profile for the next three years.</p>

<h2>Patient privacy</h2>
<p>A review request should never carry a diagnosis, a treatment, a doctor's name or anything else about why the patient attended. Collect the rating and the feedback text, nothing clinical. The patient writes whatever they choose on Google under their own account — that is their decision to make, not something your system should be pre-filling.</p>
<p>Never ask a patient to include their condition in a review as "proof", and never post on a patient's behalf.</p>

<h2>Multi-doctor practices</h2>
<p>Reviews naming individual doctors are valuable, because patients search for doctors by name. They also create friction between partners when one accumulates praise and another does not. Decide the policy before you start collecting, not after the first awkward conversation.</p>

<h2>Where the standee goes</h2>
<ul>
  <li><strong>Billing counter</strong> — the primary position.</li>
  <li><strong>Pharmacy window</strong> — catches patients who collect medicines after billing.</li>
  <li><strong>Discharge desk</strong> for inpatient facilities.</li>
  <li><strong>Diagnostic report collection</strong> — patients returning for a report are relaxed and unhurried.</li>
</ul>

<h2>What this looks like in practice</h2>
<ul>
  <li>Standees at billing and pharmacy, with a line in Gujarati.</li>
  <li>A rating step that routes clinical and service complaints to your administrator privately.</li>
  <li>No clinical information stored anywhere in the review flow.</li>
  <li>Credits deducted only when a review is actually collected.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'Is it ethical for a clinic to ask patients for Google reviews?', 'a' => 'Yes, provided the ask happens after care is complete, carries no pressure, and offers nothing in return. Ask at billing rather than in the consulting room, where a patient cannot comfortably decline.'],
        ['q' => 'Can patient details appear in the review system?', 'a' => 'They should not. Collect a rating and optional feedback text only — no diagnosis, treatment or doctor name. What the patient chooses to write on Google is their own decision.'],
        ['q' => 'How do clinics handle complaints about waiting times?', 'a' => 'Route them privately. A rating step sends unhappy patients to a message that reaches your administrator, so you learn that a particular session runs late in time to change it, rather than reading it publicly for years.'],
    ],
    'related' => ['salon', 'hotel', 'it-services'],
],

'salon' => [
    'title' => 'Google Review System for Salons and Spas',
    'meta_title' => 'Google Review QR Code for Salons & Spas — Mirror and Billing Standees',
    'description' => 'Collect Google reviews from salon clients at the chair and at billing, when they are happiest with the result.',
    'category' => 'Salon',
    'updated' => '2026-12-21',
    'hero' => 'A salon client is never happier than in the thirty seconds the chair turns around. That is when to ask.',
    'body' => <<<'HTML'
<h2>The chair-turn moment</h2>
<p>Every other trade asks at payment. Salons have something better: the moment the chair turns toward the mirror and the client sees the result. If they like it, that is the single most positive thing they will feel all day, and it happens while they are seated and stationary.</p>
<p>A standee on the mirror shelf, at seated eye level, catches exactly that moment. The billing counter is still worth a second standee, but the mirror is where the enthusiasm is.</p>

<h2>Reviews that name the stylist</h2>
<p>Salon clients are loyal to people, not shops. Reviews naming a particular stylist are valuable — clients search for them, and new clients book specifically with the named person. They also create a problem when a popular stylist leaves and takes a trail of reviews with them.</p>
<p>Encourage the mention; do not script it. Scripted reviews get filtered and breach policy. Asking "was there anything in particular you liked?" before the client writes produces the specifics naturally.</p>

<h2>Repeat clients and the once-only rule</h2>
<p>Your best clients visit monthly. They can only leave one review, so asking the same person every visit is irritating and achieves nothing. Track who has already reviewed and ask the ones who have not.</p>
<p>A client who has reviewed can still be asked to update their review after a notably good visit — that is allowed, and updated reviews count as recent.</p>

<h2>The complaint that should not be public</h2>
<p>Hair colour that did not come out as expected, a treatment that irritated the skin, a service that ran over by two hours. These are emotional and visible, and a public one-star about a colour job is read by every prospective client.</p>
<p>A rating step gets the client to tell you instead — usually before they leave, while a correction is still possible. Fixing the colour that afternoon is a far better outcome than replying to a review about it next week.</p>

<h2>Where the standees go</h2>
<ul>
  <li><strong>Mirror shelf</strong>, at seated eye level — the primary position.</li>
  <li><strong>Billing counter</strong>, facing the client.</li>
  <li><strong>Waiting area</strong> — low yield, but clients waiting have their phones out.</li>
</ul>
<p>Avoid glossy lamination near salon lighting. The spotlights throw a reflection straight across the code and phones stop reading it.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>Mirror and counter standees carrying your salon's name.</li>
  <li>A rating step so colour and treatment complaints reach you, not Google.</li>
  <li>A daily count so you can see which stylists are asking.</li>
  <li>Credits deducted only on a collected review.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'When should a salon ask for a review?', 'a' => 'At the chair turn, when the client first sees the result — that is the peak of their satisfaction and they are seated and stationary. Back it up with a standee at billing.'],
        ['q' => 'Should salon reviews mention the stylist?', 'a' => 'It helps, because clients search for stylists by name. Encourage it by asking what they liked, but never script the wording — scripted reviews get filtered.'],
        ['q' => 'How do we avoid asking the same regular client every month?', 'a' => 'Track who has already reviewed. A client can only leave one review, so repeat asking irritates your best customers for no gain.'],
    ],
    'related' => ['restaurant', 'hospital', 'gym'],
],

'retail-shop' => [
    'title' => 'Google Review System for Retail Shops',
    'meta_title' => 'Google Review QR Code for Shops — Counter Standees for Retail',
    'description' => 'Collect Google reviews at the billing counter in a retail shop, with a rating step that keeps product complaints off your profile.',
    'category' => 'IT/Computer Shop',
    'updated' => '2026-12-21',
    'hero' => 'Retail has the shortest customer contact of any trade — about ninety seconds at the counter. That is enough, if the code is in the right place.',
    'body' => <<<'HTML'
<h2>Ninety seconds at the counter</h2>
<p>A retail customer is in your shop briefly and at the counter more briefly still. There is no consultation, no meal, no appointment — just a transaction. That makes the billing counter the only realistic place to ask, and makes placement unusually important.</p>
<p>The code has to be on the customer's side of the counter, at the point where they stand while paying, facing them. Thirty centimetres too far back and it stops working.</p>

<h2>The UPI-screen problem</h2>
<p>Most retail counters already have a QR code on them — the payment one. Customers have learned to scan the code on your counter to pay, so a second code sitting beside it gets scanned by mistake, or ignored as a duplicate.</p>
<p>Keep them physically separated and make the review standee look nothing like a payment code: different colour, the word Google, a star motif, and a line of text saying what it does. A plain black-and-white square next to your UPI code will confuse people.</p>

<h2>Product complaints versus shop complaints</h2>
<p>Retail gets a particular kind of unfair review: the product failed, so the customer one-stars the shop. You did not manufacture it, but the review lands on your profile.</p>
<p>A rating step catches a good share of these. The customer who is annoyed about a product taps a low rating and tells you — at which point you can process the warranty claim and keep a customer, instead of reading about it publicly a week later.</p>

<h2>Billing software and the review moment</h2>
<p>If your counter prints a bill, the review code can go on it — most useful for customers who pay quickly and leave without pausing. If you send bills on WhatsApp, the review link goes in the same message, which is the highest-response channel Indian retail has.</p>

<h2>Repeat customers</h2>
<p>A kirana or hardware shop sees the same faces weekly. They can only review once, so asking every regular every week is the fastest way to annoy your most valuable customers. Ask new faces and the regulars who have not yet reviewed.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>A counter standee that is clearly not a payment code.</li>
  <li>The review link on printed and WhatsApp bills.</li>
  <li>A rating step so product complaints reach you and become warranty claims.</li>
  <li>Credits deducted only when a review is actually collected.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'Will customers confuse the review code with the UPI code?', 'a' => 'They will if the two look alike and sit together. Separate them physically and make the review standee visually distinct — colour, a star motif, the word Google and a line of text.'],
        ['q' => 'What if a customer reviews badly because a product failed?', 'a' => 'A rating step catches many of these before they reach Google, turning the complaint into a warranty claim you can resolve and a customer you keep.'],
        ['q' => 'Can the review link go on a printed bill?', 'a' => 'Yes, as a QR code rather than a typed URL. Nobody types a long link off a receipt. WhatsApp bills can carry the link directly.'],
    ],
    'related' => ['restaurant', 'automobile', 'it-services'],
],

'it-services' => [
    'title' => 'Google Review System for IT and Repair Services',
    'meta_title' => 'Google Review QR Code for IT Services & Computer Repair',
    'description' => 'Collect Google reviews from service customers at handover and by WhatsApp, at the moment the fix is proved to work.',
    'category' => 'IT Services',
    'updated' => '2026-12-21',
    'hero' => 'A repair customer is happiest in the ten seconds after you show them the problem is fixed. Ask then.',
    'body' => <<<'HTML'
<h2>The handover moment</h2>
<p>Service work has a moment no retail counter can match: you power the device on, the customer sees it working, and the relief is visible. That is when to ask. Half an hour later they have left with the laptop under their arm and the moment has passed.</p>
<p>For on-site work the equivalent is right after you demonstrate the fix, before you pack up your tools.</p>

<h2>On-site work has no counter</h2>
<p>Much IT and repair work happens at the customer's home or office, so there is no standee and no billing desk. The two things that work:</p>
<ul>
  <li><strong>A card handed over with the invoice</strong>, carrying the QR code. Physical, and it survives in a drawer.</li>
  <li><strong>A WhatsApp message the same day</strong>, from the technician who did the work, with the link and one line. Same day matters — the next morning the response rate has collapsed.</li>
</ul>

<h2>The review that mentions what you fixed</h2>
<p>IT customers search for problems, not for shops: "laptop screen replacement", "data recovery", "CCTV installation". Reviews that name the specific job help you surface for those searches far more than your own service list, because they come from a customer.</p>
<p>Asking "what was the problem we solved for you?" before they write tends to produce exactly that — without scripting, which would get the review filtered.</p>

<h2>Long jobs and delayed satisfaction</h2>
<p>Some work is only proved good weeks later: a network that stays stable, a recovered drive that keeps working, a CCTV system through its first power cut. For these, the handover ask is premature and a follow-up a few weeks in works better — and doubles as a service check that often finds more work.</p>

<h2>The complaint you want in private</h2>
<p>Service complaints are usually about time and expectation: the repair took three days instead of one, the quote moved, the problem came back. Most are fixable if you hear them. A rating step routes an unhappy customer to a message that reaches you, so a recurring fault becomes a callback instead of a public one-star about your reliability.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>Handover cards for the counter and the field.</li>
  <li>Same-day WhatsApp with the review link, sent by the technician.</li>
  <li>A rating step so repeat-fault complaints reach you first.</li>
  <li>Credits deducted only when a review is actually collected.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'How do service businesses collect reviews without a counter?', 'a' => 'A card handed over with the invoice, plus a WhatsApp message the same day from the technician who did the work. Same-day matters — response rates fall sharply after that.'],
        ['q' => 'When should we ask after a long job?', 'a' => 'For work only proved good later — networks, data recovery, CCTV — ask a few weeks in rather than at handover. It doubles as a service check.'],
        ['q' => 'How do we get reviews that mention the specific repair?', 'a' => 'Ask what problem you solved for them before they write. Never supply the wording — duplicate text gets filtered and breaches policy.'],
    ],
    'related' => ['cctv-security', 'internet-service-provider', 'retail-shop'],
],

'real-estate' => [
    'title' => 'Google Review System for Real Estate Agents',
    'meta_title' => 'Google Review QR Code for Real Estate Agents & Property Dealers',
    'description' => 'Collect Google reviews from buyers and sellers at possession and registration — the moments a property client is genuinely delighted.',
    'category' => 'Real Estate',
    'updated' => '2026-12-21',
    'hero' => 'Property clients are rare and slow, so every review counts double. The moment to ask is possession day.',
    'body' => <<<'HTML'
<h2>Few clients, long cycles, high stakes</h2>
<p>A restaurant serves two hundred people a day. A property agent closes perhaps a few deals a month, each after months of work. You cannot make up for missed reviews with volume, so the discipline has to be total: every closed client, every time.</p>
<p>The flip side is that a property buyer checks your reviews far more carefully than a diner checks a restaurant's. They are about to hand over their life savings on your advice. Ten detailed reviews matter more here than a hundred one-line ones do elsewhere.</p>

<h2>Possession day, not registration day</h2>
<p>Registration is paperwork and stress. Possession — handing over the keys — is the moment the client is genuinely happy, often with family present. That is when to ask.</p>
<p>For sellers, the equivalent is when the payment clears.</p>

<h2>What a useful property review says</h2>
<p>Generic praise is worth little here. The reviews that convert mention the specifics a buyer worries about: that you were transparent about defects, that the paperwork was handled correctly, that you did not pressure them, that the final price matched the quoted one.</p>
<p>Ask what mattered most to them before they write. Those are the concerns the next buyer has too.</p>

<h2>Reviews from both sides</h2>
<p>Every deal has a buyer and a seller and both can review you. Agents routinely ask only the buyer. The seller just received a large sum of money thanks to your work and is frequently the more enthusiastic of the two.</p>

<h2>The complaint that must stay private</h2>
<p>Property disputes are serious: a delayed possession, a commission disagreement, a defect that surfaced after the sale. A detailed public one-star about an agent's honesty is close to fatal in this trade, and these disputes are usually resolvable when they are raised directly.</p>
<p>A rating step routes an unhappy client to you rather than to your profile, which in a trust-based business is worth more than the extra review would have been.</p>

<h2>How to ask without a counter</h2>
<ul>
  <li><strong>A card in the possession folder</strong>, alongside the keys and documents.</li>
  <li><strong>A WhatsApp message on possession day</strong>, from you personally — not an office template.</li>
  <li><strong>A standee in the office</strong>, for clients who visit to sign.</li>
  <li><strong>On site boards and brochures</strong>, where the code can also serve enquiries.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'When should a property agent ask for a review?', 'a' => 'On possession day, when the keys change hands and the client is genuinely happy — not at registration, which is stressful paperwork. For sellers, when the payment clears.'],
        ['q' => 'How many reviews does a property agent need?', 'a' => 'Fewer than a shop, but more detailed. Buyers read property reviews carefully, so ten substantive ones outweigh a hundred one-line ones.'],
        ['q' => 'Should we ask sellers as well as buyers?', 'a' => 'Yes. Agents usually ask only buyers, but a seller who has just received a large payment is often the more enthusiastic reviewer.'],
    ],
    'related' => ['insurance-advisor', 'it-services', 'hotel'],
],

'insurance-advisor' => [
    'title' => 'Google Review System for Insurance Advisors',
    'meta_title' => 'Google Review QR Code for Insurance Advisors & LIC Agents',
    'description' => 'Collect Google reviews from policy clients at issuance and at claim settlement, the two moments an insurance client is genuinely grateful.',
    'category' => 'Insurance Advisor',
    'updated' => '2026-12-21',
    'hero' => 'Insurance is sold on trust alone. A client who can see twenty reviews is deciding about you differently from one who sees none.',
    'body' => <<<'HTML'
<h2>Trust is the entire product</h2>
<p>A client buying a policy cannot evaluate what they are buying. They cannot test it, compare it meaningfully, or know for twenty years whether it was the right advice. So they judge the advisor instead — and increasingly they do that by searching your name and reading what other clients said.</p>
<p>An advisor with no online presence is asking for that trust on the strength of a conversation. One with reviews from real clients has evidence.</p>

<h2>Two moments worth asking</h2>
<p><strong>Policy issuance.</strong> The client has made a decision they were nervous about, the paperwork went through, and they feel relieved. Ask when you hand over the policy document.</p>
<p><strong>Claim settlement.</strong> This is the stronger of the two by a wide margin. A client whose claim you pushed through — especially a health or death claim handled during a difficult period — is more grateful than almost any customer in any trade. A review from that moment is the most persuasive thing a prospective client can read about you.</p>
<p>Ask gently and with the timing judged. A family in the middle of bereavement is not to be approached with a QR code; a few weeks later, a personal message is appropriate and usually welcomed.</p>

<h2>What to keep out of it</h2>
<p>Never ask a client to mention a policy number, a sum assured, a medical condition or a claim amount. Their financial and health details are not marketing material, and a review containing them may be removed for publishing personal information in any case.</p>
<p>Ask only about their experience of working with you — the explanation, the responsiveness, the help when it mattered.</p>

<h2>Reviews also make you findable</h2>
<p>People search "insurance advisor near me" and "LIC agent in [area]". Without a Google Business Profile you do not appear at all; with one and few reviews, you appear below the advisor who has thirty. For an advisor working from a small office, this is often the only inbound channel that exists.</p>

<h2>Asking without a shop</h2>
<ul>
  <li><strong>A card in the policy folder</strong> handed over at issuance.</li>
  <li><strong>A WhatsApp message</strong> after a claim settles, written personally.</li>
  <li><strong>A standee</strong> at your desk or office for clients who visit.</li>
  <li><strong>On your visiting card</strong> — advisors meet clients in their homes, where nothing else is available.</li>
</ul>

<h2>The complaint to hear privately</h2>
<p>Complaints here are about responsiveness and clarity: calls not returned, a renewal missed, terms the client felt were not explained. All fixable if you hear them. A rating step routes an unhappy client to you instead of to a public review about an advisor who does not answer the phone — which is the one thing a prospective client will not forgive.</p>
HTML,
    'faqs' => [
        ['q' => 'When should an insurance advisor ask for a review?', 'a' => 'At policy issuance, and more importantly after a claim settles — a client whose claim you pushed through is the most persuasive reviewer you will ever have.'],
        ['q' => 'Can a review mention the policy or claim amount?', 'a' => 'It should not. Financial and medical details are not marketing material, and reviews publishing personal information can be removed. Ask about the experience of working with you instead.'],
        ['q' => 'How does an advisor without an office collect reviews?', 'a' => 'A card in the policy folder, a personal WhatsApp message after a claim settles, and the code on your visiting card for client meetings at their home.'],
    ],
    'related' => ['real-estate', 'it-services', 'hospital'],
],

'internet-service-provider' => [
    'title' => 'Google Review System for Internet Service Providers',
    'meta_title' => 'Google Review QR Code for ISP & Broadband Providers',
    'description' => 'Collect Google reviews from broadband subscribers after installation and after a fault is fixed, with complaints routed to your support desk.',
    'category' => 'Internet Service Provider',
    'updated' => '2026-12-21',
    'hero' => 'Broadband customers only think about you when it breaks. Ask at installation and right after you fix a fault.',
    'body' => <<<'HTML'
<h2>The structural problem with ISP reviews</h2>
<p>A broadband customer who is happy does not think about you at all — the internet works and you are invisible. The customer who is unhappy is extremely motivated, because their connection is down and they are angry right now.</p>
<p>That asymmetry is why ISP profiles tend to be full of one-stars from outage days and almost nothing from the hundreds of customers whose connection has been fine for three years. Fixing it means asking the satisfied majority, deliberately, at the two moments they notice you.</p>

<h2>Moment one: installation</h2>
<p>The engineer has just connected the line, the customer has tested the speed, and it works. They are pleased and the engineer is standing in front of them. This is the single best review moment in the business and most ISPs skip it entirely.</p>
<p>Give installation engineers a card with the QR code to hand over as the last step of the job.</p>

<h2>Moment two: after a fault is fixed</h2>
<p>A customer whose connection was restored quickly often feels more positive than one who never had a problem — fast resolution is memorable in a way working service is not. Ask when the ticket closes, same day, by WhatsApp.</p>
<p>Do not ask during the fault. Obviously.</p>

<h2>Outage days</h2>
<p>When an area goes down, angry customers go to Google. You cannot stop this, and you should not try. What you can do is make sure the hundreds of satisfied subscribers have already reviewed, so a cluster of outage one-stars lands on a profile with two hundred reviews rather than twelve. The difference between those two profiles after a bad week is the difference between 4.4 and 2.9.</p>

<h2>Route complaints to the support desk</h2>
<p>A rating step is worth more to an ISP than to most trades. An unhappy subscriber who taps a low rating can be routed straight into your support queue, which turns a would-be public complaint into a ticket. You also learn which areas and which engineers generate dissatisfaction, which is operational information you cannot get any other way.</p>

<h2>Renewals</h2>
<p>Monthly or annual renewal is another contact point. A customer who has just renewed has implicitly said they are satisfied — a renewal confirmation message is a natural place for a review link, for subscribers who have not reviewed before.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>Handover cards carried by every installation engineer.</li>
  <li>Same-day WhatsApp after a fault ticket closes.</li>
  <li>A review link in renewal confirmations for subscribers who have not reviewed.</li>
  <li>A rating step that feeds unhappy subscribers into your support queue.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'Why do ISPs have poor Google ratings?', 'a' => 'Because only unhappy customers are motivated to review. Satisfied subscribers never think about a connection that works. The fix is deliberately asking the satisfied majority at installation and after fault resolution.'],
        ['q' => 'When should an ISP ask for a review?', 'a' => 'At installation, once the customer has tested the speed, and the same day a fault ticket closes. Never during an outage.'],
        ['q' => 'Can we stop outage complaints reaching Google?', 'a' => 'No, and you should not try. What helps is having hundreds of reviews already collected, so a cluster of outage one-stars barely moves the average.'],
    ],
    'related' => ['cctv-security', 'it-services', 'retail-shop'],
],

'cctv-security' => [
    'title' => 'Google Review System for CCTV and Security Installers',
    'meta_title' => 'Google Review QR Code for CCTV Installers & Security Companies',
    'description' => 'Collect Google reviews from CCTV customers at commissioning and after the first service visit, when the system has proved itself.',
    'category' => 'CCTV & Security Systems',
    'updated' => '2026-12-21',
    'hero' => 'CCTV buyers research carefully before they spend. Reviews are what they research.',
    'body' => <<<'HTML'
<h2>A considered purchase</h2>
<p>Nobody buys a CCTV system impulsively. The customer has thought about it for weeks, taken two or three quotes, and is worried about being oversold or left with a system nobody will service. They will read your reviews properly — not glance at a star rating.</p>
<p>That makes substantive reviews unusually valuable here, and makes reviews that mention service after installation the most valuable of all, because that is the specific fear.</p>

<h2>Ask at commissioning</h2>
<p>The install is finished, you have walked the customer through the app, and they are watching their own gate on their phone for the first time. That is the moment — the novelty is real and the customer is impressed.</p>
<p>Hand over a card with the review code as part of the handover, along with the app instructions.</p>

<h2>Ask again after the first service call</h2>
<p>The customer's genuine worry is what happens in a year when a camera fails. A customer whose camera you replaced promptly can say so, and that review answers the exact question the next buyer has. These are worth more than installation reviews.</p>

<h2>What a useful CCTV review mentions</h2>
<ul>
  <li>That the quote was honest and the final price matched it.</li>
  <li>That the cabling was done neatly.</li>
  <li>That the app was set up and explained properly.</li>
  <li>That service calls were answered.</li>
  <li>That footage was available when it was actually needed.</li>
</ul>
<p>That last one is the most persuasive review a security installer can have — and the customer who needed footage after a theft is usually willing to say so.</p>

<h2>Commercial customers</h2>
<p>Shops, factories and societies are repeat and referral-heavy. A society secretary who reviews you is read by every other society in the area looking for the same job. Ask them specifically; the return on one commercial review is much higher than on one residential review.</p>

<h2>The complaint to hear first</h2>
<p>Complaints here are about after-sales: a camera down for weeks, an app that stopped working, a DVR nobody came to look at. These are exactly the fears a prospective buyer has, so a public one-star about them is disproportionately damaging.</p>
<p>A rating step routes those customers to you instead — and an unanswered service complaint is usually a scheduling failure you can still fix.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>Handover cards given at commissioning with the app walkthrough.</li>
  <li>A WhatsApp ask after the first service visit closes.</li>
  <li>A rating step that turns service complaints into callbacks.</li>
  <li>Credits deducted only on a collected review.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'When should a CCTV installer ask for a review?', 'a' => 'At commissioning, once the customer is watching their own camera on their phone, and again after the first service call — the second is more persuasive because after-sales service is the buyer\'s real worry.'],
        ['q' => 'What should a CCTV review mention?', 'a' => 'Honest quoting, neat cabling, proper app setup, and above all that service calls were answered and footage was available when needed.'],
        ['q' => 'Are commercial reviews worth more than residential ones?', 'a' => 'Yes. A society or factory review is read by every similar buyer in the area, so one commercial review often outperforms several residential ones.'],
    ],
    'related' => ['internet-service-provider', 'it-services', 'retail-shop'],
],

'gym' => [
    'title' => 'Google Review System for Gyms and Fitness Centres',
    'meta_title' => 'Google Review QR Code for Gyms & Fitness Studios',
    'description' => 'Collect Google reviews from members at joining and at renewal, with complaints about equipment and crowding routed to you privately.',
    'category' => 'Gym & Fitness',
    'updated' => '2026-12-21',
    'hero' => 'Gym members join on emotion and renew on results. Both are good moments to ask.',
    'body' => <<<'HTML'
<h2>Two very different moments</h2>
<p><strong>Joining week.</strong> A new member is enthusiastic, has just made a decision they feel good about, and is in the building most days. The enthusiasm is genuine but the experience is thin — they have used the place three times.</p>
<p><strong>Renewal.</strong> A member who renews after a year has voted with their money and has real results to talk about. These reviews are far more persuasive to a prospective member, because they answer the question everyone has: does anyone actually stick with it here?</p>
<p>Ask at both, but weight the renewal ask more heavily.</p>

<h2>The transformation review</h2>
<p>A member who has lost weight or got visibly stronger is the most persuasive reviewer in this trade, and they are usually proud to say so. Ask them specifically, at the moment the result becomes obvious.</p>
<p>Never write it for them, and never offer free months in exchange. Incentivised reviews breach Google's policy and can be removed along with action against your profile.</p>

<h2>Where the standee goes</h2>
<ul>
  <li><strong>Reception desk</strong>, at the point members check in — they pass it daily.</li>
  <li><strong>Near the water station</strong>, where people stand still with their phones.</li>
  <li><strong>The payment counter</strong>, for joining and renewal.</li>
</ul>
<p>Not in the training area. Nobody scans a QR code mid-set, and a standee on gym equipment lasts about a week.</p>

<h2>The two complaints every gym gets</h2>
<p>Crowding at peak hours and broken equipment. Both are real, both are fixable, and both produce one-stars that stay up for years.</p>
<p>A rating step gets these to you as information rather than as publicity. If six members tell you privately in a month that the treadmill has been out for three weeks, that is an actionable maintenance signal. If they tell Google instead, it is a permanent record of a problem you have since fixed.</p>

<h2>Cancellations</h2>
<p>A member who cancels is the most likely to leave a negative review, and the least likely to be asked for one. Asking a cancelling member for private feedback — which a rating step does naturally — gets you the real reason they left, and sometimes gets them back.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>Reception and counter standees carrying your gym's name.</li>
  <li>A renewal-time ask, weighted more heavily than the joining ask.</li>
  <li>A rating step so equipment and crowding complaints reach you as maintenance signals.</li>
  <li>Credits deducted only when a review is actually collected.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'When should a gym ask members for reviews?', 'a' => 'At joining, when enthusiasm is highest, and at renewal, when the member has real results to describe. Renewal reviews are more persuasive to prospective members.'],
        ['q' => 'Can we offer a free month for a review?', 'a' => 'No. Incentivised reviews breach Google\'s policy and can be removed along with action against your profile.'],
        ['q' => 'How do we handle complaints about broken equipment?', 'a' => 'Route them privately. Several members reporting the same machine in a month is a maintenance signal you can act on, rather than a permanent public record of a problem you have since fixed.'],
    ],
    'related' => ['salon', 'hospital', 'restaurant'],
],

'automobile' => [
    'title' => 'Google Review System for Garages and Car Services',
    'meta_title' => 'Google Review QR Code for Garages, Workshops & Car Service',
    'description' => 'Collect Google reviews from vehicle owners at delivery, when the car is washed, ready and the bill matched the estimate.',
    'category' => 'Automobile',
    'updated' => '2026-12-21',
    'hero' => 'A customer collecting a repaired vehicle that works, for the price they were quoted, is as satisfied as this trade gets. Ask there.',
    'body' => <<<'HTML'
<h2>Delivery, with the vehicle in front of them</h2>
<p>The car is ready, cleaned, and the customer has just been told the final bill. If the work is done and the price matches the estimate, that is the moment — they are relieved, standing at your counter, and about to leave.</p>
<p>If the bill does <em>not</em> match the estimate, do not ask. You will get the review you deserve, and it will stay up for years.</p>

<h2>The trust problem this trade has</h2>
<p>Vehicle owners assume garages overcharge and replace parts that did not need replacing. That suspicion is the single biggest obstacle in the business, and reviews are the most effective answer to it — specifically reviews that say the garage was honest, quoted accurately, and did not do unnecessary work.</p>
<p>Those are the reviews worth asking for. "Good service" helps far less than "told me the clutch could wait six months instead of replacing it".</p>

<h2>Service reminders are a second chance</h2>
<p>Most garages send service-due reminders. Customers who have been coming for years and never reviewed can be asked in that message — they are your most loyal customers and the easiest yes, and nobody has ever asked them.</p>

<h2>Insurance and accident jobs</h2>
<p>A customer whose insurance claim you handled — the paperwork, the surveyor, the approval — is often more grateful for that than for the repair itself. Claim handling is exactly what the next accident customer is searching for, and very few garage reviews mention it.</p>

<h2>Where the standee goes</h2>
<ul>
  <li><strong>The billing counter</strong>, facing the customer.</li>
  <li><strong>The customer waiting area</strong> — people waiting for a service have nothing to do and their phones out.</li>
  <li><strong>On the job card or invoice</strong>, as a printed code.</li>
</ul>
<p>Not in the workshop. Codes in a working bay get covered in grease within days and stop scanning.</p>

<h2>Keep the billing dispute off your profile</h2>
<p>The complaint this trade gets is always the same: the bill exceeded the estimate, or the problem came back. Both are resolvable at the counter and ruinous in public.</p>
<p>A rating step routes the unhappy customer to a message that reaches you, usually while they are still on the premises — which is the only point at which a billing disagreement can actually be settled.</p>

<h2>What this looks like in practice</h2>
<ul>
  <li>A counter standee and a code on the job card.</li>
  <li>A review link in service-due reminders for customers who have not reviewed.</li>
  <li>A rating step so billing disputes reach you at the counter.</li>
  <li>Credits deducted only when a review is actually collected.</li>
</ul>
HTML,
    'faqs' => [
        ['q' => 'When should a garage ask for a review?', 'a' => 'At delivery, when the vehicle is ready and the bill matched the estimate. If the bill exceeded the estimate, resolve that first — asking then produces exactly the review you would expect.'],
        ['q' => 'What should a garage review ideally mention?', 'a' => 'Honesty and accurate quoting. Vehicle owners suspect garages of unnecessary work, so a review saying you advised against a repair is worth more than generic praise.'],
        ['q' => 'Can service reminders be used to ask for reviews?', 'a' => 'Yes, for long-standing customers who have never reviewed. They are your easiest yes and usually nobody has ever asked them.'],
    ],
    'related' => ['retail-shop', 'it-services', 'cctv-security'],
],

];
