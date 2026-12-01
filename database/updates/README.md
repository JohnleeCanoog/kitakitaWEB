# Database updates

Put every change to the database here as a new `.sql` file, for example
`2027_01_15_add_job_photos.sql`. Files run in name order, once each, when someone runs
`php database/install.php`. The installer records them in the `schema_migrations` table.

- Do not edit `schema.sql` or a file here that has already run somewhere. Add a new file.
- Write SQL that works on both MariaDB (XAMPP) and MySQL 8 (hosting): plain
  `ALTER TABLE ... ADD COLUMN ...` without `IF NOT EXISTS`.
- End every statement with `;` at the end of a line. Lines starting with `--` are comments.
