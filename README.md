# Post Archive

WordPress plugin that adds an **Archived** post status for blog posts. Archived posts stay in wp-admin for review (Avada/Fusion Builder meta intact) but are not visible to site visitors. Archiving frees the public URL slug by appending `_old`.

Compatible with **WordPress Multisite** — activate on individual sites or network-wide — and themes such as Avada that run secondary `WP_Query` loops.

Built by [637 Digital](https://637digital.com). Source: [github.com/637-Digital/Post-Archiver-WP](https://github.com/637-Digital/Post-Archiver-WP).

## Install

1. Copy the `post-archive` folder into `wp-content/plugins/`, or zip the folder and upload via **Plugins → Add New → Upload**.
2. On Multisite you can either:
   - **Network Activate** from Network Admin → Plugins (every site, including new sites created later), or
   - Activate only on the individual site(s) that need archiving (**Plugins** in that site’s dashboard).
3. Archive data is always stored **per site** — each blog has its own archived posts.

### Multisite notes

- The plugin is not marked network-only, so both activation modes are supported.
- Network activation enables the plugin on every site (including sites created later).
- Per-site activation leaves other sites unaffected until you activate there too.
- No cross-site archive index; use each site’s **Posts → Archived** filter.

## Usage

### Send to Archive

From **Posts**:

- Row action: **Send to Archive**
- Bulk actions: **Send to Archive**
- Edit screen: **Post Archive** metabox → **Send to Archive**

Effects:

1. Post status becomes `archived`
2. Original slug is saved in post meta `_archived_original_slug`
3. Slug becomes `{original}_old` (or `{original}_old-{ID}` if that slug is taken)
4. Post disappears from the public site (loops, feeds, singular URL → 404)

### Review

Open **Posts** and use the **Archived** status tab (same pattern as Drafts / Pending).

### Restore to Draft

- Row action / bulk / metabox: **Restore to Draft**
- Status returns to `draft`
- If the original slug is still free, it is restored and the meta key is cleared
- If another post already uses that slug, the `_old` slug is kept and an admin notice explains what happened

## Front-end behavior

- Singular URLs for archived posts return **404** (preview/edit only via wp-admin)
- Queries that use `post_status=any` or broad status arrays have `archived` stripped on the front end
- Core sitemaps exclude archived posts; Yoast / Rank Math hooks are also filtered when those plugins are present

## Requirements

- WordPress 5.8+
- PHP 7.4+
- Blog posts only (`post` post type) in v1

## License

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 [637 Digital](https://637digital.com).
