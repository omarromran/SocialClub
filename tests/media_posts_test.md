# Media and link posts manual test checklist

- Run `database/migrations/004_media_posts.sql` in phpMyAdmin after the earlier migrations.
- Set `upload_max_filesize=25M`, `post_max_size=30M`, and `max_file_uploads=2` in XAMPP `php.ini`; restart Apache.
- Log in as a normal user and create text-only, image, video, and link posts. Confirm the composer preserves caption/link input after validation errors.
- Confirm invalid MIME files, oversized files, `file.php.jpg`, data URLs, and media-plus-link submissions are rejected.
- Confirm the same media/link renderer appears in home, post detail, profile, search, activity, and shared-post DMs.
- Remove and restore a post as an admin; confirm it disappears and then returns in feeds/search/profile and shared DMs show “This post was removed”.
- Delete a user as an admin and confirm their avatar and post media files are removed.
- Confirm non-admins cannot open `admin.php` or `admin-actions.php`, and invalid CSRF POSTs return 403.
- Try SQL-like text in the admin user search box; it must be treated as plain search text and cannot alter results.
