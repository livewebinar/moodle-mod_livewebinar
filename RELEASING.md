# Releasing LiveWebinar Meeting

1. Update `$plugin->release` and increment `$plugin->version` in `version.php`. Use a build number in the form YYYYMMDDXX. Check the [previous release](https://marketplace.moodle.com/plugins/mod_livewebinar/versions) before choosing the number. Keep the minimum Moodle version unchanged unless requirements have changed.
2. Run the plugin tests and check the GitHub Actions results for each Moodle branch. Verify the participant and organiser views separately on a test site.
3. Tag the tested commit on `main` with the release number, e.g. `1.0.4`, and push the tag. Build the archive from that tag. A local Moodle installation can contain development overrides.
4. Attach the ZIP to the GitHub release. Check that the archive has a single `livewebinar/` directory and includes `livewebinar/version.php`.

```sh
release=1.0.4
git archive --format=zip --prefix=livewebinar/ --output="../mod_livewebinar-${release}.zip" "$release" -- . ':!.github' ':!RELEASING.md'
unzip -t "../mod_livewebinar-${release}.zip"
```

5. Sign in as a maintainer in [Moodle Marketplace](https://marketplace.moodle.com/plugins/mod_livewebinar/versions). Add the new version, upload the same ZIP, review the supported Moodle versions and release notes, and publish. Verify the build number in the public listing.
