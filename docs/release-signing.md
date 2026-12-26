# Signed extensions

Our own extensions are published on GitHub. Each release contains a signature (`.zip.sig`) next to the ZIP file. Since version 7.0.0, External Files in Media Library only installs and updates them, if this signature is valid. So nobody could provide a changed file.

This page is for the developers of these extensions and for everyone, who writes an own one.

## Extensions of other developers

Your own extension does **not** need a signature, also if it is on GitHub. Only these repositories of `threadi` are checked:

* `external-files-from-aws-s3`
* `external-files-from-google-cloud-storage`
* `external-files-from-google-drive`
* `external-files-from-webdav`

A changed copy (fork) of one of these extensions is not checked either, if its header `Update URI` contains its own repository.

## What is checked

* **Installation** via the quickstart and the list of services.
* **Updates** in the backend, automatic updates and updates via WP CLI, as long as External Files in Media Library is active. An update must also come from the repository of the extension.

A ZIP file, which is installed by hand under Plugins → Add New → Upload Plugin, is not checked.

This text is signed (Ed25519): the name of the extension, the version (the tag on GitHub) and the SHA-256 hash of the ZIP file, each in an own line after the line `efml-extension-v1`. So an old release could not be offered as a new version. The check is in `app/Plugin/Signatures.php`, which also contains the public keys. They reach the websites via wordpress.org and therefore independently of GitHub.

## Setup

### 1. Create the keys

Run this command twice on your own computer: for the used key and one in reserve.

`php -r '$k = sodium_crypto_sign_keypair(); echo "Private: ", base64_encode(sodium_crypto_sign_secretkey($k)), "\nPublic: ", base64_encode(sodium_crypto_sign_publickey($k)), "\n";'`

* **Private keys** (88 characters): only save them in your password manager, never in a repository, an email or a chat.
* **Public keys** (44 characters): enter both in
  * `Signatures::PUBLIC_KEYS` in `app/Plugin/Signatures.php` of this plugin
  * `EFML_SIGN_PUBLIC_KEYS` in `bin/sign-release.php` of each extension

### 2. Save the key on GitHub

In each repository of the extensions:

1. "Settings" → "Environments" → "New environment" with the name `release`.
2. Enable "Required reviewers" and add yourself. Leave "Prevent self-review" disabled, otherwise you could not approve your own releases.
3. "Deployment branches and tags" → "Selected branches and tags" → add a rule for tags: `*.*.*`.
4. "Environment secrets" → `EFML_SIGNING_KEY` with the **used** private key. The key in reserve is not saved on GitHub.

Enable two-factor authentication for your GitHub account: who takes over the account could also sign.

### 3. Publish a release

1. Create a tag with the version number, e.g. `2.2.0`.
2. Under "Actions" the job "Sign and publish the release" waits for your approval. Only approve it, if you have started this release yourself.
3. After that, the release contains the ZIP file and its signature `.zip.sig`.

Do not change the files of a release afterwards and do not rename its tag, otherwise the signature is not valid.

## Change the key

There are always two public keys, so the change does not need any waiting time:

1. Save the key in reserve as `EFML_SIGNING_KEY` in all repositories. New releases are valid for all websites right away.
2. Create a new key in reserve.
3. Publish a new release of all extensions, so their newest release is signed with the new key.
4. Replace the old public key with the new one in reserve, in this plugin and in all extensions, and publish a new release of this plugin.

**Has the private key been stolen?** Do the same steps right away and check before, whether there are releases, which are not from you. The old key is only blocked on a website, after it has installed the new release of this plugin.

**Are both keys lost?** Create two new ones and publish a release of this plugin with them first. Websites with an older version refuse new releases of the extensions until their update.

## Error messages

The reason is also listed in the log of the plugin.

| Message | Reason |
|---|---|
| This release is not signed | the file `.zip.sig` is missing in the release |
| The signature of this release is not valid | the file has been changed, the tag has been renamed or it is signed with an unknown key |
| The signature could not be loaded from GitHub | GitHub is not reachable or limits the requests |
| The update does not come from the GitHub repository of this extension | another plugin has changed the source of the update |
