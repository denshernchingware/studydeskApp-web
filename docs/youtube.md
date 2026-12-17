# StudyDesk YouTube setup

1. Enable YouTube Data API v3 in your Google Cloud project.
2. Create a Web application OAuth client. Use an External consent screen for separate Google accounts. In Testing, add each account as a test user. Request YouTube read-only access.
3. Set YOUTUBE_CLIENT_ID, YOUTUBE_CLIENT_SECRET, and YOUTUBE_REDIRECT_URI in the local .env. Register the same complete callback URL with Google (for local development use a localhost URL Google accepts, or an authorized HTTPS tunnel; Google may reject a .test hostname).
4. Sign in to StudyDesk using the same host as the callback. Visit the YouTube page, Connect YouTube, then choose your private playlist. Watch Later cannot be synced.
5. For background imports ensure the Laravel scheduler is running. You can run php artisan youtube:sync manually.

Tokens are encrypted at rest and not rendered on pages. Disconnect removes locally stored Google tokens and attempts to revoke the grant. It stops imports and deletes imported video records and their study blocks. Users can also revoke access at https://myaccount.google.com/permissions. Read-only access does not modify YouTube playlists.

Google's testing status limits access to named test users and refresh tokens may expire after seven days. Verify the app for public rollout using Google's production-readiness guidance.
