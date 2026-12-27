This folder is the runtime data directory of PYP Encoder UI. It must be writable by the web server user and must never be publicly served.

It contains:
- config.json        admin username, password hash, base URL setting
- projects/          pyp.project.json files and metadata (contains secrets)
- licenses.json      built-in license endpoint store (contains project signing keys and licenses)
- uploads/           temporarily extracted ZIP uploads
- builds/            encoded packages and build metadata
- work/              temporary staging during encoding
- ratelimit/         login throttle counters

Back up config.json, projects/ and licenses.json. Default retention removes builds/uploads after 7 days.
