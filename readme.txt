=== VideoWhisper Video Conference ===
Contributors: videowhisper
Tags: video conference, webrtc, meetings, video chat
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.8.10
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Small group video meetings with push to talk, screen sharing, chat and optional turnkey streaming setup.

== Description ==

Host small video meetings on your WordPress site. Create a room, share its invitation and let people join in their browsers. Use it for office hours, lessons, team catch-ups and community meetings of up to four participants.

Share a screen, chat, raise a hand or use push to talk. Choose which WordPress roles can create rooms and whether each meeting is public, members-only or private by invitation. A compatible signaling server is required. Configure your own server or connect an existing service from the optional setup tab.

Includes optional push to talk, camera/microphone selection, local device checks, connection diagnostics and configurable app defaults. Participants decide whether to use push to talk: hold the talk button, or focus it and hold Space/Enter, to speak; release to mute. Leaving the mode keeps the microphone muted until the participant unmutes it.

Configure a compatible server manually or use the optional VideoWhisper connection tab for streaming setup with an existing account or a testing account where available. Existing contacts and new contacts have separate forms. Consent and provider terms apply; connecting is optional.

The First call checklist tests signaling, the WordPress callback and TURN. Create a private test room and copy its invitation from the same screen. The optional Support tab prepares a request for the connected contact.

Access settings control site-wide room management and joining roles. Pages can create a frontend management page with [videowhisper_conference_manager]. Authorized managers can create, edit, invite and move rooms to Trash. App settings include signed participant capacity, initial layout/panel/theme, media and mute defaults, push to talk, screen-sharing button visibility and shortcode height.


Create and publish a meeting, then choose Open conference to use its own /conference/room-name/ frontend URL. Invite participants with a copyable link. Optionally embed [videowhisper_conference id="123"] on another page. Participants choose a display name and explicitly connect. Camera/microphone access is optional. Select devices before joining or switch them in a meeting; local checks help resolve permission or device errors. Connection diagnostics show aggregate decoded media counters, receive rate, latency and direct/TURN routing, with a copyable redacted report. Includes chat, screen sharing, gallery/speaker layouts, and host mute requests, spotlight and removal. Responsive panels stack below video on narrow screens. Theme controls support light, dark and the system preference (default). Raised hands are visible on participant tiles and in the people panel.

The built-in conference app uses peer-to-peer mesh for up to four participants, a technical browser and bandwidth safety limit. There is no recording, SFU, analytics or remote asset loading. CRM registration is optional and requires explicit administrator consent. Hosts are users authorized to manage the meeting. Access settings delegate conference-only permissions to selected roles for own rooms or all rooms; server credentials/settings remain administrator-only. Site-wide joining rules allow all signed-in users, selected roles, or visitors, while each room may impose stricter member/private-invitation rules. Defaults retain existing room access. New meetings require signed-in members by default. Choose Private for guest invitations containing a random access key, or Public for anyone with the room URL. Existing access settings are preserved. Private links are bearer capabilities: keep them confidential and replace the key in the meeting editor when needed. Key replacement applies to new connections; it does not disconnect participants already in a meeting.

A separately operated VideoWhisper signaling server with the conference extension is required. The plugin does not include media server infrastructure. Self-hosting is supported: https://github.com/videowhisper/videowhisper-webrtc .

== External services ==

= Administrator-configured VideoWhisper signaling server =

A separately operated VideoWhisper server is required to authenticate participants, exchange WebRTC connection information and deliver room events/chat. The administrator manually selects its HTTPS origin and account under Settings. There is no built-in default service account. For optional CRM registration and account-linked support, see the FAQ. Activating the plugin, saving settings or viewing the entry form does not contact a signaling service.

Only after a participant checks the connection consent box and chooses Join meeting does the browser connect to that configured origin's /conference Socket.IO namespace. It sends the account name, a pseudonymous member/guest identifier, an expiring signed room credential, room identifier, chosen display name, chat, moderation/room events, and WebRTC session descriptions and ICE network candidates. The network connection exposes the participant's IP address and connection metadata to the provider. The server authenticates against this WordPress site's /wp-json/videowhisper-conference/v1/auth callback, sending the account token and room credential. The account token is never included in browser configuration. The configured server may retain account usage totals and operational diagnostics according to its operator's policy; the standard conference module holds chat in memory until the room empties.

An administrator can explicitly run the First call check before any participant joins. The check sends a short-lived test credential to the configured signaling server and uses the configured TURN provider for a relay allocation. It uses no camera or microphone.

The provider is selected by the site administrator. For VideoWhisper-operated hosting, the applicable terms and privacy policy are:
https://www.videowhisper.com/view.php?p=Terms+of+Use
https://www.videowhisper.com/view.php?p=Privacy+Policy
For self-hosted or other operated servers, the site owner must publish that operator's identity, endpoint, retention, terms and privacy policy to participants before enabling meetings. VideoWhisper policies do not cover independently operated servers.

= STUN/TURN connectivity services selected by the server operator =

After joining, the browser uses the ICE servers supplied by the configured signaling server to discover network routes and, where required, relay encrypted audio/video/screen media. STUN receives the participant's IP address, port and connection requests, not meeting chat or media. TURN receives connection metadata, relay credentials and encrypted media packets; it is used when the selected network path requires relaying. Participant browsers also receive session/network metadata and enabled media directly or through TURN. The application does not record media.

The plugin does not hard-code a STUN/TURN provider. The compatible VideoWhisper server can supply an operator-configured coturn server; without coturn configured, that server's default is Google's public STUN endpoint stun:stun.l.google.com:19302. This is conditional on the operator's server configuration, not an independent connection on plugin activation. For that Google service:
https://policies.google.com/terms
https://policies.google.com/privacy
For VideoWhisper-operated TURN, use the VideoWhisper terms/privacy links above. Other STUN/TURN providers require their own terms/privacy disclosure by the site owner. Server operators can replace the Google fallback with their own ICE configuration.

= Local storage and bundled libraries =

A signed HttpOnly session cookie identifies guests on this site. A browser preference stores the selected theme locally. Private invitation keys can appear in browser history or site access logs; meeting pages send no-referrer/no-store headers and request no indexing. Keep private invitations confidential. Browser credentials expire after one hour; reload to obtain another authorized session. Generic public post REST/search/oEmbed discovery does not expose meeting content.

There is no plugin analytics, remote script/font loading or automatic GitHub/Socket.IO documentation request. Socket.IO is bundled locally. Its socket.io documentation URL in a protocol-version error is informational text, not a contacted service. Ordinary documentation/support links are opened only if a user follows them.

== Source and translations ==

= Translations =

The plugin is internationalized with the videowhisper-video-conference text domain, including client labels supplied through WordPress gettext. Locale catalogs and development translation templates are not installed with this package. After directory publication, community translations can be supplied through translate.wordpress.org and standard WordPress language packs.

= Source and build =

The exact public browser source, dependency lockfile and build tools are available at:
https://github.com/videowhisper/WebRTC-Video-Conference/tree/ab8545fdaaaf4717b36f10809c94a4fe8575c411

Use Node.js 22+ and run `npm ci` followed by `npm run build`. The WordPress meeting build and setup script are in `dist-wordpress/assets/`. The isolated build is in `dist/assets/` and is installed under `assets/standalone/`. PHP source is included directly. Installed packages exclude development source, tests and translation catalogs.

SHA256 of the WordPress browser assets:
conference.js: 812812d1869b48ecdfa6c1d6f81195c3d4ea0967103297975a0ca8bc422c7d42
conference.css: db771cbfc515dca27607ec1e43757836d1b229193a9955e0fb25ec46b3c06c7f
setup.js: 754127475e65b9a127b3fb322526ad76e22fc91c09ca62f85d32fe8f8731eb7f
standalone/conference.js: be6dfc8d541ae85d0607e01fb130bbd4836d5976f1ca19ae1aaad3b0a2c30abd
standalone/conference.css: db771cbfc515dca27607ec1e43757836d1b229193a9955e0fb25ec46b3c06c7f

WordPress supplies React and JSX for the default meeting page. The shortcode iframe loads a separate locally bundled React build. Both use the same permission checks, server configuration and invitation handling. No runtime executable assets are downloaded from GitHub or another CDN.
### Local extension hooks

Installed plugins can filter `videowhisper_conference_app_assets_v1` to supply a compatible local script and stylesheet after room authorization. Return `script_url`, `style_url` and `version`, with optional public presentation data in `app_options`. URLs must be under the WordPress plugins URL. The app receives the same `window.videowhisperConfig`, root element and the dependencies for its declared runtime. The filter's second argument identifies the `web-conference` app and its versioned configuration contract.

Use `videowhisper_conference_settings_tabs_v1` to append an administrator-only settings tab. Provide a unique tab key with `label` and `render` entries and register any options separately with the WordPress Settings API. Room access, consent and signaling authorization remain the host plugin's responsibility.

== Frontend room management ==

Under Settings > Access select roles that may create/manage their own rooms, roles that may manage all conference rooms, and site-wide joining eligibility. Private invitation keys never bypass site role restrictions. Users with Manage Options retain administrative management. Access changes invalidate previously issued join credentials but do not end an already established peer media session.

Under Settings > Pages select a published page containing [videowhisper_conference_manager], or explicitly create one. Authorized users can create, edit, open, invite and move rooms to Trash there. Other users do not see room listings. Enable the optional Video Conference section in the top-right user menu. Individual published rooms retain /conference/room-name/ URLs and their embed shortcode. These actions do not contact an external service.

== Installation ==

1. Install and activate on WordPress 6.9+ / PHP 8.2+.
2. Under Video Conference > Settings enter the HTTPS signaling server origin, dedicated account name and token.
3. On the Node server enable the reviewed conference extension. Set this dedicated account's loginURL to the callback shown in Settings. Do not replace another integration's callback.
4. Create and publish a Video Conference. Choose Signed-in members, Private invitation with access key, or Public under Meeting access and invitations.
5. Use Open conference in the meeting list/editor, then Invite to copy its link. Open that same invitation in another browser; do not create a second room. The shortcode is optional.
6. Exclude /conference/* and admin-post.php?action=vwconf_app (and the legacy action=vwc_app route) from page caches. The app sends no-store headers. Test two separate browsers over HTTPS, set provider limits and configure TURN for cross-network use.

= Scheduled conference seats =

With [VideoWhisper Appointment Booking](https://wordpress.org/plugins/videowhisper-appointment-booking/) 0.11.2 or later, create an event with the room owner as host and publish a registration page. From **My Video Conferences**, edit the room and select both under **Conference reservations**. The four-person room offers three attendee seats after allocating the host’s place.

With Appointment Booking 0.13.0 or later, site admins can check the Video Conference integration under **VideoWhisper → Appointment Booking → Integrations**. This room workflow offers free attendee reservations.

Attendees sign in and reserve a seat. They open the conference from My Bookings when the slot starts. Reconnecting uses the same reservation. The booked end or cancellation closes the reservation’s media access. A private room still requires its invitation key.

The optional managed-media and seminar extension interfaces require a compatible, separately configured provider. Ordinary meetings use the bundled application. Seminar access additionally requires a current named reservation and a ready relay.

== Frequently Asked Questions ==

= Can Paid Videochat performers schedule a conference? =

With Paid Videochat 8.1.4.8 and Appointment Booking 0.14.0 or later, eligible performers can choose Video Conference from **Performer Dashboard → Meeting sessions**. They select a published registration page, share the registration link and manage reservations in the same dashboard. The four-person room has one place for the host and three attendee seats. Active access ends after individual seat cancellation, event cancellation or the scheduled end in the supplied app.


= Can I configure the meeting interface? =

The App tab lets administrators choose initial layout, panel, appearance and media defaults, a participant limit of two to four, screen sharing button visibility and shortcode height. Participants still consent before joining and can adjust their controls. Saved browser appearance takes priority. Everyone should leave and rejoin after a capacity change. Screen sharing visibility is a presentation setting, not a server access rule.


= Does activation connect to VideoWhisper? =
No. Configure manually. Participants explicitly consent before connecting to your chosen server.

= Can I use an existing server? =
Yes, after an operator reviews and enables the additive /conference namespace. Existing legacy endpoints remain separate. Never change a production server without a rollback plan.

= Does deactivation delete meetings? =
No. Settings and meetings are retained on deactivation and deletion. Remove them deliberately through WordPress before deleting the plugin if desired.

= How can I connect a streaming account or request VideoWhisper support? =

The VideoWhisper connection tab optionally contacts https://consult.videowhisper.com/wp-json/video-live-support/v1/remote/ for registration, email-code login, owned account listing/creation and streaming settings retrieval. Opening this tab or activating the plugin makes no CRM request. Only an administrator's explicit POST action sends data. Loading the registration form sends network metadata; login/registration sends email, name where supplied, website URL, plugin identifier and selected answers after consent. Confirmation sends the email code; later actions send a server-side expiring contact session and selected account credential. These credentials never enter browser form fields, JavaScript or logs. The provider may create the requested streaming account during registration confirmation according to its available service plans and quotas. The plugin does not initiate a purchase or require an additional plugin.

For an optional VideoWhisper streaming service connection, import the account under Connect, then open Check streaming service status and verify domain. Existing installations can sync their imported settings. Review the separate consent checkbox and save it to refresh streaming plan status. Choose Verify domain when verification is required. The site sends the account credential, plugin identifier and site URL securely to https://consult.videowhisper.com for status checks and verification. The provider sends a challenge to the public WordPress REST endpoint. The signed response does not disclose the credential. The site must be publicly reachable over HTTPS. Status may refresh in the background after consent. Disconnect the importing CRM session to stop checks. Manual self-hosting requires none of these steps.

Import copies the product's allowed streaming settings. If the selected owned account has a different callback, WordPress shows the property, current hostname when available, and proposed callback. Confirming asks a compatible provider to verify this website with a short-lived signed challenge. The provider compares the reviewed fingerprint before changing the callback. A changed callback requires a fresh review. Setting an empty callback uses the same website proof. WordPress sends the callback URL, current fingerprint, one-time nonce and proof key server-to-server over HTTPS. The public proof returns only the challenge signature. WordPress reads the provider settings again before importing. Older providers require manual callback setup. A named testing-account request also sends the proposed product and site-based account name. Refresh account details reads the current plan and callback status. Sync streaming settings reapplies the selected account's compatible settings. Switch or create an account shows the connected contact's account list. Disconnect removes the current administrator's local CRM session and retains imported manual settings, meetings and provider accounts; remote session retention and revocation follow provider policy. Support links include site/plugin details when opened.

With a connected contact, the optional Support form sends the message you enter, this website and plugin identifier, and the plugin names, versions and activation statuses you select to VideoWhisper. A short-lived private review lets you edit the message and review department fields before submitting a support conversation.

CRM terms and privacy policy:
https://www.videowhisper.com/view.php?p=Terms+of+Use
https://www.videowhisper.com/view.php?p=Privacy+Policy

== Changelog ==

= 0.8.10 =
* Clarify streaming service availability, plan status and optional domain verification. Preserve existing imported account bindings and manual settings.

= 0.8.9 =
* Accept bounded capacity from an installed, trusted media provider for opted-in private meetings. Existing peer-to-peer meetings and bookings retain the established capacity.

= 0.8.8 =
* Add optional streaming service status and signed domain verification after an explicit VideoWhisper account import. Manual server setup remains available.
* Improve Connect account selection, reviewed callback changes and shared account conflict handling.
* Add guarded extension contracts for compatible managed private-room media and booked seminar providers. Ordinary meetings and reservations keep their existing behavior.

= 0.8.7 =
* Keep the meeting chat composer accessible on small screens and improve compatibility with optional local media transports.
* Refresh the public browser source and security-maintained development dependencies.

= 0.8.5 =
* Give clear guidance when registration needs a different name, an existing contact login or a retry.

= 0.8.4 =

* Load WordPress React on the normal meeting page and bundled React in the shortcode iframe. Both use the same meeting access, invitations and media settings.

= 0.8.3 =
* Move optional VideoWhisper account and support details to the FAQ.

= 0.8.2 =
* Optional streaming-registration choices start blank. Required select fields ask for a deliberate choice.

= 0.8.1 =
* Offer free scheduled Conference reservations from the Paid Videochat Performer Dashboard.
* Keep the signed room capacity, named admission and access cutoff when a host cancels an event or an individual seat.

= 0.8.0 =
* Connect a free Appointment Booking event from a published room in My conferences.
* Reserve the host’s place using the signed room participant limit. Recheck attendee access at the lobby, during playback and on reconnect.


= 0.7.9 =

* Document local extension hooks for installed meeting interfaces and conference settings tabs.

= 0.7.8 =
* Use the shared Connect forms for optional streaming account setup and private support review.

= 0.7.7.1 =
* Update the reviewed WordPress 7.2 compatibility metadata.

= 0.7.7 =
* Validate the Support subtab URL selector.

= 0.7.6 =
* Review a setup or account support request in VideoWhisper using the connected contact and optional plugin information.

= 0.7.5 =
* Show the connected account, plan limits and callback status with separate account refresh, settings sync and callback controls.

= 0.7.4 =
* Accept secure WebSocket signaling origins in imported settings.

= 0.7.3 =
* Highlight site-related streaming accounts, show proposed testing account names and review callback replacements before confirmation.

= 0.7.2 =
* Prioritize accounts associated with the site through the provider's verified domain records.

= 0.7.1 =
* First-call checklist with an administrator-only signaling, callback and TURN allocation check, plus a private test invitation.
* Registration checkboxes, existing-code login, relevant accounts first, and organization quota information.


= 0.7.0 =
* Optional push to talk with a site default, participant choice and keyboard/touch controls; release, focus loss, reconnect and host mute close the microphone.
* Existing/New contact tabs, responsive account forms and bottom terms/privacy/support links.
* Optional turnkey setup linked from manual server settings.
* Includes App, Access and Pages settings, frontend room management, device selection, diagnostics and safe callback setup.


= 0.2.5 =
* Use the distinct vwconf prefix for PHP declarations, stored data, hooks and WordPress identifiers.
* Migrate existing demo settings and meetings without changing frontend invitation URLs or access policies.
* Remove development translation files from installation; retain internationalization and standard language-pack support.
* Document signaling and conditional STUN/TURN service use, transmitted data and provider policies.
* Harden malformed meeting editor and legacy URL handling.


= 0.2.4 =
* Keep the installable package limited to runtime and required licenses; link exact public client source and build instructions.
* Recheck current WordPress host permissions and deleted member accounts during new signaling authentication.
* Reject malformed settings input without overwriting the existing configuration.

= 0.2.3 =
* Center the entry form and prioritize your name, media choice, consent and Join meeting.
* Move invitations below Join meeting and remove the oversized inactive camera placeholder.
* Keep entry controls readable and accessible on narrow screens; support Enter to join.

= 0.2.1 =
* Keep shared source/release editions synchronized with the PHP Unicode room-title fix.

= 0.2.0 =
* Add frontend conference URLs and Open conference links in the meeting list/editor.
* Add explicit member/public/private access and copyable invitation links with private access keys.
* Explain missing sign-in/access keys before joining; retain existing access defaults.
* Stack chat/people/invitations below media on narrow screens, show raised-hand feedback, and add light/dark/system themes.

= 0.1.3 =
* Use WordPress core React through wp-element rather than bundling a second renderer.

= 0.1.2 =
* Keep member-only meeting content out of generic public post REST endpoints.
* Correct muted camera/microphone indicators when joining without media and keep the meeting timer current.
* Tested with VideoWhisper server 2026.11.10 and its conference namespace.

= 0.1.1 =
* Show a clear setup notice and administrator settings link instead of an empty meeting frame when the server is unconfigured.

= 0.1.0 =
* Initial development candidate: manual configuration, meeting access and small-room conferencing.

== Screenshots ==

1. Four-participant conference gallery using synthetic test media.
2. Responsive mobile meeting with chat below the video.
3. Connect an event and registration page in the conference owner’s dashboard. The four-person room shows three available attendee places before reservations.

== Upgrade Notice ==

= 0.7.7 =
Use the First call tab to verify signaling, your callback and TURN. Connected site administrators can request setup or account help from the Support tab. Back up the site before upgrading.

= 0.7.0 =
Back up files and database. Rooms, invitations, server settings and access are retained. Push to talk is optional and off by default. Reload meeting tabs after updating; everyone should leave and rejoin after a capacity change.


= 0.2.5 =
Back up the database before updating. Settings and rooms migrate to vwconf identifiers; frontend invitations and legacy app links stay supported. To roll back, restore both the database backup and previous plugin ZIP.


= 0.2.0 =
Existing access settings are retained. New frontend URLs and invitations simplify joining. Reload existing app tabs after updating; credentials are bound to the current meeting access policy. Older 0.1.x releases do not support private access keys: unpublish private-key rooms before any downgrade.

= 0.1.3 =
Uses the WordPress core renderer for compatibility and directory compliance.

= 0.1.2 =
Use server 2026.11.10 or later with conference support enabled. Improves joining without camera/microphone.

= 0.1.1 =
Improves the unconfigured meeting experience. Server patch approval is still required before live media testing.

= 0.1.0 =
Initial development candidate. Review server compatibility and release readiness before public deployment.
