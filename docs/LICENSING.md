# Optional remote licensing

An owner publishes one signed JSON document per installation. OpenHR fetches that document over HTTPS. The owner receives no HR records through this mechanism. The server can observe the client address, installation identifier and request times. Use opaque IDs, restrict logs and agree retention with the operator.

## Owner setup

Run the publisher with PHP CLI and OpenSSL on an owner-controlled machine. It needs no application database or deployment credentials. Keep the signing key and a protected recovery copy outside the web root, Git checkout and customer systems. Use a dedicated key separate from release signing and backups. The example assumes a private key directory and a pre-created publication directory writable only by the owner. Give the static server read access via the directory's inherited group.

~~~sh
umask 077
export OPENHR_LICENSE_PRIVATE_KEY_FILE=/secure/openhr-owner/license-private.pem
export OPENHR_LICENSE_DIRECTORY=/srv/openhr-owner/licenses
# Generate once. Never overwrite a working key.
test ! -e "$OPENHR_LICENSE_PRIVATE_KEY_FILE" || exit 1
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out "$OPENHR_LICENSE_PRIVATE_KEY_FILE"
openssl pkey -in "$OPENHR_LICENSE_PRIVATE_KEY_FILE" -pubout -out /secure/openhr-owner/license-public.pem
openssl pkey -pubin -in /secure/openhr-owner/license-public.pem -outform DER | openssl dgst -sha256
~~~

Share the public PEM and independently verify its fingerprint. Generate a distinct ID for each installation, for example with `openssl rand -hex 16`. IDs accept 8 to 80 ASCII letters, digits, underscores or hyphens. Use the same case throughout.

~~~sh
# Example lifecycle, run each command only when intended.
php tools/licensing/publish.php issue customer_001 365
php tools/licensing/publish.php suspend customer_001
php tools/licensing/publish.php renew customer_001 30
php tools/licensing/publish.php reactivate customer_001
~~~

Issue creates an active license. Suspend and reactivate preserve expiry. Renew adds whole 24-hour days from the later of now or current expiry and preserves suspension. Renew an expired license before changing its status. Each renewal adds time, so check the published expiry before retrying a command with an uncertain outcome.

The publisher verifies the existing signature and ID, serialises updates with a lock and atomically replaces `<id>.json` on the same filesystem. Use a single publishing host. Back up the latest documents alongside a restricted record of operator, date, installation, action and reason. Restoring an older signed document can reverse a suspension.

## Serve the signed document

Use a dedicated HTTPS origin reachable from the installation. Restrict access to the matching ID and a separate random bearer token per customer. Disable shared caching and directory listings. Serve only the exact JSON file. Keep the CLI, private PEM, lock and temporary files inaccessible. The following example belongs inside a dedicated TLS-enabled Nginx virtual host, or a private static origin behind the existing trusted TLS proxy.

~~~nginx
location = /licenses/customer_001.json {
    root /srv/openhr-owner;
    include /etc/nginx/private/customer_001-auth.conf;
    limit_except GET { deny all; }
    default_type application/json;
    add_header Cache-Control "private, no-store" always;
    try_files $uri =404;
}
location / { return 404; }
~~~

The included file should be readable only by the server administrator. Provision it through the owner's secret manager. Replace the placeholder with a unique random value, for example 32 bytes encoded as hex. Avoid logging request headers or placing credentials in URLs.

~~~nginx
if ($http_authorization != "Bearer REPLACE_WITH_INSTALLATION_TOKEN") { return 403; }
~~~

Check that unauthenticated requests fail and that authenticated clients can read only their document. Verify TLS certificates, origin access controls, and cache behaviour before enabling clients. No additional hosted service is required if an approved origin already exists.

## Configure OpenHR

Set the following runtime values for both the web service and its scheduled jobs.

| Variable | Value |
|---|---|
| `OPENHR_LICENSE_ID` | The exact installation ID, for example `customer_001` |
| `OPENHR_LICENSE_URL` | Full endpoint, for example `https://licenses.example.org/licenses/customer_001.json` |
| `OPENHR_LICENSE_PUBLIC_KEY_PEM` | Verified multiline public PEM, including delimiters |
| `OPENHR_LICENSE_TOKEN` | Optional read-only bearer secret without the Bearer prefix. Required by the example origin. |

Run `php cron/license.php` once and then every 15 minutes. Confirm successful refresh before handing over access. Suspension restricts business writes on the next successful refresh. Login, reading and exports remain available. During an outage, cached active access lasts at most 72 hours from the last successful fetch and ends at the signed expiry if that comes first. Restore connectivity and refresh after renewal or reactivation. Test suspension, outage and recovery on a disposable installation before rollout.

Existing installations without licensing configuration remain unrestricted. A person controlling the runtime can alter the configuration or code. Signed licensing supports cooperating deployments and cannot enforce control over an independently administered host.

The public envelope contains `payload` and `signature`, both standard Base64. The signature covers the exact decoded UTF-8 JSON bytes using RSA with SHA-256. A monotonically increasing signed revision prevents an earlier document from replacing a newer cached one, including changes within the same second. Other claims are `installation`, `status` (`active` or `suspended`), `issued_at` and `expires_at` (integer Unix seconds). Keep clocks synchronised. Run `php tests/license-publisher.php` to check the publisher using disposable keys and files.

## Recovery

The web app reads storage/license.json locally. An incomplete configuration, expired document or unverified cache pauses business POST requests with HTTP 423. Account recovery, sign-in, MFA, sign-out, reads, exports and scheduled operational jobs continue. Settings shows the status and last verification time. The license does not prevent database maintenance or replace access controls.

For a failed refresh check the scheduled command, TLS, permissions, clock, endpoint ID and public key. If rotating keys or replacing a damaged cache, stop scheduled refreshes and preserve the prior cache privately outside the application. Verify the latest document and key directly with the owner, then move the old cache aside, run the refresh and check Settings before restarting the schedule. Never copy the private key to the app.
