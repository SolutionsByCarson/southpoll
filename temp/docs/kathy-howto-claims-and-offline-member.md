# Staff how-to: verifying check/cash claims; setting up a member who cannot use the site

Written 2026-12-03 for Kathy (site admin). Sent by Carson's agent. Facts checked against the plugin on that date:
claims tab = `MembershipsPage` (tab `claims`, actions approve / reject / record via `Payments\OfflineClaims`); CSV imports =
SouthPoll → Import / Export (`Admin\Csv\UsersResource`, `FarmsResource`, `ListingsResource`); geocoding = Status page button
"Geocode farms missing coordinates"; member login = `/members/login/`. Approving a claim calls `StatusEngine::activate()`,
which extends from the current end date when the membership is still active (calendar-year alignment kept).

Assumptions flagged to Carson: members without e-mail get an office-controlled address (unique per account; plus-addressing
such as registry+name@southpoll.com if the registry mailbox supports it); the office then holds that member's login.

---

Subject: Two office jobs on the new site: verifying check payments, and setting up a member who can't use a computer

Hi Kathy,

Here are the steps for the two things you asked about. Both happen in wp-admin under the SouthPoll menu.

PART 1 – Verifying check and cash payments

When a member chooses "I paid by check or cash" on the site, nothing is activated until you confirm it. Those are the "claims".

1. Go to SouthPoll → Memberships and click the "Claims to verify" tab. The tab shows a count when any are waiting. The SouthPoll dashboard also has a "Verify claims" button that takes you to the same place.
2. Each row shows when it was submitted, the farm and owner, the amount and method they claimed, any note they typed, and the membership's current status with its end date.
3. Match the row against the check you received: the farm or owner name and the amount. Deposit the check as usual.
4. When the check is in hand, use the small form in the row:
   - Activation date: the date you received the check. Leave it blank to use today.
   - Note: anything useful for later, such as the check number.
   - Click Approve. The membership activates immediately. If it was still active, the new year is added to the end of the current term, so the end date stays aligned. The member automatically gets the activation e-mail and a receipt.
5. If a check never arrives, or the claim is wrong, type the reason in the Note box and click Reject. The member is e-mailed that the claim was rejected and can submit a new one.
6. Check arrived but there is no claim? Scroll down on the same tab to "Record an offline payment": enter the farm ID (shown under the farm name on SouthPoll → Farms), method Check, the amount, the date received and the check number as the note, then click "Record & activate". The membership activates and the member gets the same e-mails.

PART 2 – Setting up a member who cannot use the site themselves

The site needs an account and an e-mail address behind every farm. For a member with no e-mail, use an address the office controls and can read; it must be different for each account. The office then owns that login and does everything for the member.

Step A – Create the account

1. SouthPoll → Import / Export, pick Users, click Template and open it in Excel.
2. Fill one row: email (the address the office will use), first_name, last_name, phone, address1, city, state, zip. Put yes in verified, no in suspended, and no in notify_all.
3. Save as CSV, choose the file under CSV file, click "Check file (dry run)", then "Import valid rows". No e-mail goes to anyone.

Step B – Create the farm

1. Same page, pick Farms, download the Template.
2. Fill one row: leave farm_id blank; owner_email is the address from Step A; name is the farm name; owner_name; breeder_number; address1, city, state, zip; phone; offerings are what they sell, separated by | (for example bulls|cows|heifers; the choices are bulls, cows, heifers, steers, semen); status active; contact_form_enabled yes if the office will pass messages on, otherwise no; about is the description shown on the farm page. Leave email and website blank unless the farm has them.
3. Check file (dry run), then Import valid rows. Note the farm ID that now shows under the farm on SouthPoll → Farms.
4. SouthPoll → Status → click "Geocode farms missing coordinates" so the farm gets its pin on the map.

Step C – Activate the membership

The member pays by check, so use "Record an offline payment" from Part 1, step 6, with the farm ID from Step B. The activation e-mail and receipt go to the office address. The farm now appears in the member directory.

Step D – Photos and classified listings

The easiest way is to use the member's own login, since the office owns it:

1. Open southpoll.com/members/login/ and click "Forgot your password?". Enter the office address from Step A; the reset link arrives there. Set a password and keep it in the office records.
2. Log in with it. Under My Farm you can add the logo, banner and gallery photos and edit the description. Under My Listings → New listing you can create classified ads with photos exactly as a member would.
3. Log out when you are done. Your own admin account cannot do this part, because staff accounts have no farm of their own.

If you prefer not to log in as the member, listings can also be created from the Listings import on the Import / Export page (the e-mail from earlier today explains that route), but farm photos can only be added through the member login.

If anything looks wrong, use the feedback button on the site or reply to this e-mail.

Thanks,
Carson
