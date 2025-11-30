# Admin Login Credentials

## PERMANENT Admin Credentials

**⚠️ THESE CREDENTIALS ARE PERMANENT AND SHOULD NOT BE CHANGED**

**Email:** `admin@afromarry.com`  
**Password:** `admin123`  
**Login URL:** `http://localhost/afromarry/admin/login.php`

These credentials are defined in `config/admin_config.php` and are used throughout the system.

---

## How to Get/Reset Admin Credentials

### Method 1: Check Existing Admin
Open in browser:
```
http://localhost/afromarry/database/get_admin_info.php
```

This will show you the admin email if one exists.

### Method 2: Reset/Create Admin Password (Easiest)
Open in browser:
```
http://localhost/afromarry/database/reset_admin_password.php
```

This will:
- Create an admin user if one doesn't exist
- Reset the password to: `admin123`

### Method 3: Create Admin via Script
Open in browser:
```
http://localhost/afromarry/database/create_admin_user.php
```

---

## Database Default

The database.sql file creates a default admin user with:
- **Email:** `admin@afromarry.com`
- **Password Hash:** `$2y$10$dgdJwVyZ7n4PyVfyKWL1vu0lmFUJiBfN9CBWIVLp8MOdIMhtXL5e.`
- **Password:** `admin123` (permanent)

---

## Configuration

All admin credentials are defined in `config/admin_config.php`:
- `ADMIN_EMAIL` = `admin@afromarry.com`
- `ADMIN_PASSWORD` = `admin123`
- `ADMIN_FULL_NAME` = `System Administrator`

These constants are used by all admin reset scripts to ensure consistency.

---

## Troubleshooting

If you can't login:
1. Make sure the admin user exists in the database
2. Run `reset_admin_password.php` to set a known password
3. Check that you're using the admin login page: `/admin/login.php` (not `/auth/login.php`)

