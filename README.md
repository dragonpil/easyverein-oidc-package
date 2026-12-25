# EasyVerein OIDC for Joomla 6

This Joomla extension package connects Joomla 6 to EasyVerein as an
OpenID Connect provider and is backward-compatible with Joomla 5.
It supports frontend login and optional administrator login. Users, groups
and selected profile data can be synchronized using configurable EasyVerein
claims. Local Joomla groups that are not mapped can be preserved.

Author and maintainer: **Robert Banniza**

## License

Copyright (C) 2026 Robert Banniza. This project is licensed under the
[GNU General Public License, version 3 or later](LICENSE). Commercial use is
permitted under the same license. When distributing the extension or a
modified version, comply with the GPL's source-code and license requirements
and retain applicable copyright notices. The GPL does not require contributors
to submit changes back to this project.

Contents:
- Component: com_easyverein_oidc
- Module: mod_easyverein_oidc_login
- Administrator module: mod_easyverein_oidc_admin
- Authentication plugin: authentication/easyverein_oidc
- Package: pkg_easyverein_oidc

Features:
- OpenID Connect login with EasyVerein
- Configurable scopes (e.g. openid profile myself custom)
- Claim mapping to Joomla user fields
- Group synchronization by mapping EasyVerein groups to Joomla groups
- Option to preserve unmanaged Joomla groups
- Avatar synchronization from the picture claim
- Frontend module with a login button, greeting and optional avatar
- Separate backend module for login on the Joomla administrator page
- Language files for English, German, Italian, French and Spanish
- Designed for Joomla 6 and backward-compatible with Joomla 5; Joomla 6.2.2
  does not require the Joomla 6 backward compatibility plugin.

Important backend fields (Component -> Options):
1. OIDC Connection
- OpenID Configuration URL
- Client ID
- Client Secret
- Redirect URIs for frontend login, backend login and the claim test. Register
  all three displayed URIs with the EasyVerein OIDC client.
- Scopes: openid profile myself custom

2. Claim and Group Mapping
- Claim mapping (JSON)
  Example for standard fields:
  {
    "username": "username|preferred_username|sub",
    "name": "name|given_name family_name|myself.name",
    "email": "email|myself.primary_email",
    "external_id": "",
    "avatar": "picture|profile.picture|myself.profile_picture",
    "nickname": ""
  }

  - Alternatives are evaluated from left to right. A non-empty nickname
    overrides the display name.
  - Use & to join claims and literal text in double quotes, e.g.
    myself.street & " " & myself.address_suffix. For quotes and backslashes
    inside literal text, use \" and \\ respectively (JSON syntax).
    & binds more tightly than |: missing & " " & other | fallback. If all
    claims in a combined expression are missing, the alternative is used;
    otherwise, missing parts are empty and outer whitespace is trimmed.
    Literal text alone, such as "Unbekannt", is also supported. Invalid
    formulas return no value. Legacy formulas such as given_name family_name
    remain supported. Edit formulas directly in the table and save.
  - Splitting: `(myself.address1, " ", 1, R)` returns `6B` for
    `Dr. Zuber-Strasse 6B`; `(myself.address1, " ", -1, L)` returns
    `Dr. Zuber-Strasse`. The syntax is
    `(claim path, "delimiter", position, direction)`; the delimiter is a
    non-empty JSON string. L/R means left/right. A positive position (starting
    at 1) returns the corresponding part from that side. A negative position
    removes that many parts from the opposite side and keeps the remainder on
    the specified side, including its delimiters. Without a delimiter, position
    1 returns the entire value; nonexistent positions and an empty remainder
    return no value, allowing an alternative to be used. Position 0 and invalid
    syntax are not allowed. Expressions can be combined with & and |.
  - A numeric external_id is interpreted as a Joomla user ID. EasyVerein sub
    and myself.id are not Joomla IDs and must not be used for this purpose.
    If in doubt, leave the field empty.
  - Existing saved mappings are not overwritten during upgrades.
  - Mappings for Joomla profile fields and published user fields are also
    supported. The Joomla User - Profile plugin must be enabled for profile
    fields. Supported custom field types: text, textarea, url, integer, list
    (single selection only) and radio. For list/radio, provide the stored option
    value, not its visible text. Unsupported types are not displayed. Empty or
    invalid values do not overwrite existing data. Joomla checks the logged-in
    user's core.edit.value permission before saving. Synchronization occurs at
    frontend login, not during the claim test. Errors are shown as warnings;
    individual writes are not atomic.

- Group claim paths
  The dropdowns show paths to arrays with numeric entries from the loaded
  claim test, e.g. groups or myself.member_groups, rather than individual claims
  such as groups.0. Multiple paths can be added. Saved paths remain available
  even if the test user does not contain them; unwanted paths can be removed.
  Empty arrays cannot be detected in the test. Without JavaScript, the text
  field remains available as a fallback.

- Group map (visual editor; stored as JSON)
  New installations contain no group mappings. Each organization must configure
  its own EasyVerein groups and Joomla targets.
  Example (group names and IDs are placeholders):
  {
    "Members": [10],
    "Board": [11]
  }
  Existing saved mappings remain unchanged during upgrades. A previously saved
  default mapping must be removed manually if necessary. Values may be Joomla
  group IDs or group names. Single values without a list are also accepted and
  converted to lists when saved in the editor. Other invalid structures must be
  corrected in the JSON; the editor preserves them unchanged. An invalid mapping
  still prevents login to avoid accidentally assigning incorrect group permissions.

- Managed Joomla groups are determined solely by the targets of all group
  mappings. Multiple EasyVerein groups can assign the same Joomla group.
  Previously selected managed_group_ids are ignored. Check mappings and group
  preservation before the first login after upgrading!

- Keep unmanaged Joomla groups
  When enabled, local Joomla groups outside the managed set are preserved.
  When disabled, unmanaged groups are also removed. If no group would remain,
  the Joomla group with ID 2 is assigned as a fallback.

3. Profile Sync
- Sync avatar image
- Avatar directory (default: images/easyverein-avatars)
- Default groups for new users

Development and build:
- PHP 8.1 or later with the `zip` and `simplexml` extensions is required.
  Node.js is required for the JavaScript tests.
- `bash build/build_package.sh` creates
  `build/dist/pkg_easyverein_oidc-<Version>-SNAPSHOT.zip`.
- The base version is specified exclusively in `VERSION`. Change and commit
  that file for the next version. The build writes it into all five manifests
  in the ZIP; the source manifests are templates and are not changed.
- For local release builds: `bash build/build_package.sh 1.1.0` or
  `bash build/build_package.sh 1.1.0-rc.1`. The base version must match `VERSION`.
  After building a stable ZIP, generate its Joomla update metadata with
  `php build/build_update.php 1.1.0`.
- Run tests:
  `for file in tests/*_test.php; do php "$file" || exit 1; done` and
  `sh tests/run_group_fields.sh`.
- Generated files under `build/dist/` are not committed. Existing local packages
  and Git history are preserved.

GitHub Actions:
- Pushes to feature branches and pull requests first run syntax checks, then
  PHP and JavaScript tests; they do not publish anything. The tests use PHP
  8.1, 8.3, 8.4, 8.5 and 8.6 and do not replace testing in Joomla itself.
- A successful push to `pre-release/**`, e.g. `pre-release/staging`, creates a
  GitHub prerelease with a ZIP and an automatically numbered tag, e.g.
  `v1.0.0-rc.42`. The number is the GitHub Actions run number.
- A successful push to `master` creates a stable release with a ZIP and the
  base-version tag, e.g. `v1.0.0`. Before each such push, `VERSION` must be
  increased: an existing tag causes an error and is not modified. Manually
  pushed tags do not trigger publication.
- Stable releases also publish `update.xml` for Joomla's package update server.
  The package manifest points to the latest stable release; prereleases are not
  advertised to Joomla. Existing installations of versions without an update
  server need a manual upgrade before they can use automatic update discovery.
- The release job creates the tag for the tested commit and requires
  `contents: write` for both the tag and the release. GitHub Actions must have
  write access to the repository; tag rules may need to allow the Actions token.
  If the tag is created but the release fails, inspect the state manually
  before retrying.
- Creating the GitHub repository and the initial push are separate steps.

## Contributing

### Development environment

1. Clone the repository and enter its directory:
   ```sh
   git clone REPOSITORY_URL
   cd easyverein-oidc-package
   ```
2. Install Git, Bash, Node.js and PHP 8.1 or later. The build and test
   environment requires the PHP extensions `zip`, `simplexml`, `dom`, `curl`
   and `openssl`. For full functional testing, use a separate Joomla 5 or
   Joomla 6 test installation and an EasyVerein test client if needed.
   Joomla 6 requires PHP 8.3 or later.
3. Create a feature branch from the current `master`:
   ```sh
   git switch master
   git pull --ff-only
   git switch -c feature/kurze-beschreibung
   ```
   In a fork, `origin` points to your fork; keep the branch synchronized with
   the project repository's current `master`.

### Branches and pull requests

- Develop changes in short-lived `feature/` branches and submit pull requests
  against `master`. Describe the purpose, user impact and tests run; link the
  relevant issue when applicable.
- `pre-release/**` is intended for targeted prereleases: every successful push
  to such a branch creates a public GitHub prerelease in that repository. Do not
  push experimental data or secrets there.
- A push to `master`, including a merge, creates a stable release after CI
  succeeds. `VERSION` must contain an unpublished base version. An existing tag
  causes the release job to fail. Tags are created by CI, not pushed manually to
  trigger publication.
- Merge pull requests only after CI passes and the changes have been reviewed.
  Branch protection with required checks and review must be configured in the
  GitHub repository settings; the workflow file alone does not enforce these rules.

### Change requirements

- Submit small, understandable changes; preserve existing behavior and saved
  configuration during upgrades. Cover new or fixed behavior with focused tests
  and documentation where appropriate.
- Support Joomla 5 and 6 and the PHP versions in CI. For installation, upgrade,
  login or group changes, also test the built package in isolated Joomla test
  installations.
- Provide user-facing text through Joomla language keys. Keep the existing
  English source files, translations and manifest entries consistent.
- Do not commit credentials, tokens, personal data, production claims,
  organization-specific group mappings or generated files from `build/dist/`.
  Make examples clearly identifiable as such.
- Contributions must be eligible for distribution under GPL-3.0-or-later.
  By submitting a contribution, confirm that you have the right to license it
  under those terms and retain any applicable third-party notices.

### Automatic translations with DeepL

Contributions require automatic translation and the installed pre-commit hook.
Each contributor needs their own DeepL API key. Register on the
[DeepL developer page](https://www.deepl.com/de/developers), then create or
retrieve the key in the DeepL console.

The **DeepL API Developer** plan is free and currently includes a total of
1,000,000 characters for translation; this allowance does not renew monthly.
The former **DeepL API Free** plan is no longer available for new subscriptions.
Prices, allowances and terms may change; refer to the
[DeepL API plans overview](https://support.deepl.com/hc/de/articles/360021200939-DeepL-API-Pakete)
for the authoritative information.

The local pre-commit hook translates new and changed English Joomla texts into
German, Italian, French and Spanish. It runs on commits containing language-file
changes; an API key is technically needed only when new or changed texts require
translation. English remains the source. On the first run, existing German
translations are preserved; missing language files and their manifest entries
are generated if necessary.

1. Install `pre-commit` (e.g. with `pipx install pre-commit`) and run
   `pre-commit install` in the repository.
2. Set your DeepL API key in the current shell without writing it to a file or
   shell history:
   ```sh
   read -s DEEPL_API_KEY
   export DEEPL_API_KEY
   ```
   After the first command, enter the key and press Enter. You may use the same
   key as in LarpManager; it is not copied from its configuration. A new
   terminal process needs the key again.
3. Run initially or for a manual check:
   ```sh
   pre-commit run translate --all-files
   ```
4. Review the generated language files, manifest entries and
   `.translation-sources.json`, and stage them with the English source. If the
   hook changes files, it intentionally stops the commit; commit again afterward.

Only source texts added or changed since the last run are translated. Changing
an English text overwrites its corresponding translation; manual corrections are
otherwise preserved. The committed `.translation-sources.json` stores only
checksums of the source texts, not credentials. Review translations and preserved
placeholders for correctness.

The hook sends English language texts requiring translation to DeepL; language
files must therefore not contain secrets or personal data. Usage may incur
charges. PHP with `curl`, `dom` and `simplexml` is required. Automated tests use
a simulated service and need neither a key nor network access.

### Local checks before a pull request

Run from the repository directory:

```sh
find . -path './.git' -prune -o -path './build/dist' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
node --check tests/group_fields_test.js
bash -n build/build_package.sh
sh -n tests/run_group_fields.sh
find . -path './.git' -prune -o -path './build/dist' -prune -o -name '*.xml' -print0 | xargs -0 -n1 php -r 'if (simplexml_load_file($argv[1]) === false) { exit(1); }' --
for file in tests/*_test.php; do php "$file" || exit 1; done
sh tests/run_group_fields.sh
bash build/build_package.sh
```

GitHub Actions repeats the syntax checks and tests with the documented PHP
matrix. The automated tests use test doubles and do not replace an installation
or a real EasyVerein login test.

### Further recommended quality assurance

- Enable branch protection and required review on GitHub.
- Automate Joomla 5 and Joomla 6 installation and upgrade tests in CI, including
  group preservation and backend access.
- Add end-to-end tests with an isolated OIDC test provider and browser tests for
  the frontend, administrator area and group mapping.
- Introduce static PHP analysis, an agreed code-style check and automated
  dependency updates; keep the version matrix and checks current.
- Check language files for complete keys and placeholders and review the
  translations for accuracy.

Installation in Joomla:
- Extensions -> Install -> upload the package ZIP

### Set up login

A quick guide is also available under Components -> EasyVerein OIDC -> Options
on the "Setup" tab. Frontend and backend login can be configured independently.

1. Under Components -> EasyVerein OIDC -> Options -> OIDC Connection, enter the
   OpenID Configuration URL, Client ID and Client Secret. Register the three
   displayed redirect URIs for frontend, backend and claim test exactly as shown
   with the EasyVerein OIDC client, and save. The display accounts for
   subdirectories and any previously saved frontend URI.
2. Under Claim and Group Mapping, select "Sign in with EasyVerein and load
   claims" and review the claim mapping. To map groups, select the appropriate
   group claim path and create the desired mappings under "EasyVerein to Joomla
   group mapping". Enable "Keep unmanaged Joomla groups" to preserve local
   groups that are not mapping targets. Under Profile Sync, review the default
   groups for new users and save.
3. Under System -> Plugins, enable "Authentication - EasyVerein OIDC" and
   "User - Joomla".
4. **Frontend, optional:** Under System -> Site Modules, create an "EasyVerein
   OIDC Login" module. Publish it in a frontend template position, assign it to
   the desired menu items and make it accessible to guests and logged-in users.
   The button, greeting and avatar can be configured in the module.
5. **Backend, optional:** Map an EasyVerein group to a Joomla group with the
   global `core.login.admin` or `core.admin` permission. Under System ->
   Administrator Modules, create an "EasyVerein OIDC administrator login"
   module, publish it in the `login` position and make it accessible to guests.
   Configure the button label, colors, shape, font and font size in the module.
   A frontend module is not needed for backend-only login.
6. Test each configured login using its EasyVerein button. The normal Joomla
   administrator login form remains available. Only a currently matching group
   mapping authorizes EasyVerein backend login; locally preserved groups alone
   are not sufficient. Joomla also checks the user's effective permissions.
   Without a matching backend group, no user is synchronized during backend login.

Additional notes:
- Automatic account matching by Joomla ID, username or email also applies to the
  backend. A linked account may retain additional local permissions, including
  super user rights. Carefully review claim reliability and uniqueness, existing
  accounts and group preservation before enabling access. Keep an independent
  local Joomla administrator as an emergency account.
- Backend login synchronizes users, groups and optionally avatars; profile and
  custom-field synchronization still takes place only at frontend login. Normal
  Joomla logout ends the backend session, not the EasyVerein session.
- Back up the Joomla database before upgrading. The migration copies nested
  settings only when the corresponding flat value is missing or empty; in a
  conflict, the existing flat value remains active. Check the options afterward.
- The claim test uses saved component options. Unsaved changes are lost when
  starting the test login.
- In earlier development versions, Joomla limited the client secret field to
  99 characters. After upgrading, re-enter and save any longer secret in full;
  a previously truncated value cannot be recovered.
- Frontend login and the claim test use PKCE S256 and the saved token endpoint
  authentication method. EasyVerein supports client_secret_post and
  client_secret_basic; select the method matching the client, save and start a
  new login for each attempt. For invalid_client, check the client ID, secret
  and EasyVerein client settings without disclosing the secret.
- If a profile synchronization warning appears after successful login, check
  the `com_easyverein_oidc profile sync failed` entry in the web server's PHP
  error log. The User - Profile plugin must be enabled for Joomla profile
  fields; for user fields, also check field status and permissions. Do not share
  claim values, credentials or tokens from logs.
- A new claim test removes previously cached claim values, even if the new test
  fails. Do not share claim values or tokens for troubleshooting.
- If EasyVerein supplies a populated custom claim in the ID token and UserInfo
  returns the same claim as an empty string, the ID token value is retained
  during the merge. Other UserInfo values take precedence.
- Existing users are matched by the configured external ID claim, username or
  email. Check claim trustworthiness and permissions before use; blocked Joomla
  users are not automatically unblocked.

Security:
- The module/component does not bypass third-party licenses.
- Tokens are used only for the OIDC flow and are not displayed in plain text.
