# AWOS Database Setup

These steps are for the Ubuntu server running MySQL 8 and PHP CLI. The MySQL account `awos_app` is the application's database account; it is separate from the usernames stored in the `users` table.

## 1. Create the database and application account

Connect as a MySQL administrator:

```bash
sudo mysql
```

For a fresh installation, create the database and an app account with a MySQL-generated password:

```sql
CREATE DATABASE awos
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER 'awos_app'@'localhost' IDENTIFIED BY RANDOM PASSWORD;
```

MySQL prints the generated password. Copy it directly into the server's private `config/database.php`; do not commit it, put it in a script, or share it in chat. The file should return this configuration shape:

```php
<?php
return [
    'host' => 'localhost',
    'database' => 'awos',
    'username' => 'awos_app',
    'password' => 'PASTE_THE_MYSQL_GENERATED_PASSWORD_HERE',
];
```

Keep the real `config/database.php` on the server and in the local ignored file. The tracked `config/database.example.php` is a template only; never upload it over the real config.

Grant the normal application permissions and temporarily grant `CREATE` and `REFERENCES`. The schema script needs `CREATE` for the tables and `REFERENCES` to add the foreign key from `access_tokens.user_id` to `users.id`:

```sql
GRANT SELECT, INSERT, UPDATE, DELETE ON awos.* TO 'awos_app'@'localhost';
GRANT CREATE ON awos.* TO 'awos_app'@'localhost';
GRANT REFERENCES ON awos.* TO 'awos_app'@'localhost';
EXIT;
```

If the database and `awos_app` account already exist, do not run `CREATE DATABASE` or `CREATE USER` again. Connect with `sudo mysql` and apply only the grants needed:

```sql
GRANT SELECT, INSERT, UPDATE, DELETE ON awos.* TO 'awos_app'@'localhost';
GRANT CREATE ON awos.* TO 'awos_app'@'localhost';
GRANT REFERENCES ON awos.* TO 'awos_app'@'localhost';
EXIT;
```

If the app account password needs to be changed, use MySQL's `ALTER USER ... IDENTIFIED BY RANDOM PASSWORD` and update `config/database.php` to the new generated value before running the PHP scripts. Do not change only one side of the database credentials.

## 2. Create the application table

Run this from the server's project directory, not from a browser:

```bash
cd ~/vietnes/awos.duckdns.org
php cli/create_schema.php
```

The script creates:

- `users`: unique application usernames and password hashes.
- `access_tokens`: unique SHA-256 token hashes associated with `users(id)`.
- `apc_readings`: one row per received UPS snapshot, associated with its owner in `users(id)`.
- `apc_reading_fields`: one row per APC field, associated with its snapshot in `apc_readings(id)`. It retains `raw_value`, stores parsed numeric readings in `DECIMAL(14,4)`, text/status values in `VARCHAR(255)`, and units separately in `VARCHAR(32)`.

`CREATE TABLE IF NOT EXISTS` does not bypass MySQL privileges; the account still needs `CREATE` even if the tables already exist. The foreign keys also require the temporary `REFERENCES` privilege.

## 3. Remove the temporary schema privilege

After `create_schema.php` completes successfully, connect as a MySQL administrator and remove the temporary `CREATE` and `REFERENCES` privileges from the application account:

```bash
sudo mysql
```

```sql
REVOKE CREATE ON awos.* FROM 'awos_app'@'localhost';
REVOKE REFERENCES ON awos.* FROM 'awos_app'@'localhost';
SHOW GRANTS FOR 'awos_app'@'localhost';
EXIT;
```

Keep `SELECT`, `INSERT`, `UPDATE`, and `DELETE` as required by the app. With `CREATE` and `REFERENCES` revoked, do not rerun `create_schema.php` as `awos_app`; an administrator must temporarily grant both privileges again for future schema changes.

## 4. Add an application user

The `users` table stores application login accounts, not MySQL accounts. Create one interactively on the server:

```bash
cd ~/vietnes/awos.duckdns.org
php cli/create_user.php
```

The script asks for a username and hidden password twice, hashes the password using PHP `password_hash()` with `PASSWORD_DEFAULT`, and inserts it using a prepared statement. Do not pass the application password as a command-line argument.

## 5. Create an API access token

Create a token for an existing application user:

```bash
cd ~/vietnes/awos.duckdns.org
php cli/create_token.php
```

Enter the user's application username when prompted. The command generates a cryptographically random token, stores only its SHA-256 hash in `access_tokens`, and prints the original token once. Copy it to the device or client that sends readings; it cannot be recovered from the database later. Send it over HTTPS in the `Authorization: Bearer <access_token>` request header. Do not save the token in source control, shell history, or public files.

The `awos_app` database account needs `SELECT` on `users` and `INSERT` on `access_tokens` to create tokens; the documented application grants already include both.

## Security notes

- The `cli/` directory is outside Apache's `public_html/` document root; keep command-line scripts there.
- Keep `config/database.php` private and ignored by Git. Never place secrets in `public_html/`.
- Use the least privileges above; do not grant `ALL PRIVILEGES` to `awos_app`.
- The MySQL-generated database password and the value in `config/database.php` must match exactly.
