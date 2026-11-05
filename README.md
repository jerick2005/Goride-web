# GoRide

GoRide is a web-based ride-hailing system built with procedural PHP and MySQL. It provides three separate interfaces — passenger, driver, and administrator — with ride booking, live maps, notifications, reporting, and fare management.

## Tech stack

- **Backend:** PHP (procedural, PDO for MySQL)
- **Database:** MySQL, database name `goride`
- **Frontend:** Bootstrap 5, Font Awesome, vanilla JavaScript (loaded from CDNs)
- **Maps:** Leaflet + OpenStreetMap (loaded from CDNs)

## Requirements

- XAMPP (Apache + MySQL + PHP 8.x) or an equivalent LAMP/WAMP stack
- PHP extensions: `pdo_mysql`, `fileinfo`, `session`
- Internet access for CDN assets and map tiles

## Getting started

1. Place the project in your web root, for example `C:\xampp\htdocs\Goride`.
2. Start **Apache** and **MySQL** from the XAMPP control panel.
3. Create a MySQL database named `goride`.
4. Import the database schema. **No SQL dump is included in this repository** — see [Database](#database).
5. Check the database credentials (they are currently hardcoded in each page):
   - Host: `localhost` (admin pages use `127.0.0.1`)
   - Database: `goride`
   - User: `root`
   - Password: *(empty)*
6. Open <http://localhost/Goride/LNS.php>.

The app creates the `driver_preferences` table and upload folders on demand, but the core tables must already exist.

## Directory structure

```text
Goride/
├── LNS.php                     # Login, signup, and password-reset request (public entry point)
├── reset_password.php          # Token-based password reset
├── logout.php                  # Shared logout handler
│
├── 1homepage/                  # Passenger (rider) interface
│   ├── homepage.php            # Dashboard, fare estimate, booking, notifications
│   ├── Map.php                 # Live map, ride booking and tracking
│   ├── History.php             # Ride history, filters, cancellation, ratings
│   ├── Profile.php             # Passenger profile and avatar upload
│   ├── Settings.php            # Account, password, and notification settings
│   ├── Report.php              # Submit and review reports
│   ├── passenger_report_ajax.php
│   ├── driver_profile.php      # Driver details and reviews
│   ├── Aboutus.php
│   └── uploads/                # Passenger avatars (runtime, not tracked)
│
├── DriverDash/                 # Driver interface
│   ├── driverdashboard.php     # Ride requests, accept/reject, start/complete
│   ├── Map.php                 # Driver map and navigation
│   ├── History.php             # Driver ride history
│   ├── Profile.php             # Profile, vehicle, license and photo uploads
│   ├── Settings.php            # Driver preferences and password
│   ├── driver_report.php       # Report a passenger
│   ├── driver_report_ajax.php
│   └── uploads/                # Driver photos/licenses (runtime, not tracked)
│
├── admin/                      # Administrator interface
│   ├── 1admindashboard.php     # Statistics, charts, recent bookings
│   ├── 2adminusers.php         # Manage passengers, drivers, and admins
│   ├── 3admindrivers.php       # Manage drivers and restrictions
│   ├── 4adminsettings.php      # Admin profile and password
│   ├── 5adminFareManagement.php# Locations and fare table
│   ├── admin_reports.php       # Review and act on user reports
│   ├── admin_reports_ajax.php
│   └── adminlagout.php         # Admin logout (legacy spelling)
│
├── IMG/                        # Logo and branding images
├── PROF/                       # Sample/profile images used by the UI
└── uploads/                    # Report evidence uploads (runtime, not tracked)
```

## Main routes

### Public

| Route | Purpose |
| --- | --- |
| `LNS.php` | Login, signup, and password-reset request |
| `reset_password.php?token=...` | Set a new password using a reset token |
| `logout.php` | End the session and return to `LNS.php` |

### Passenger (`1homepage/`)

| Route | Purpose |
| --- | --- |
| `homepage.php` | Dashboard: nearby drivers, fare estimate, booking, notifications |
| `Map.php` | Leaflet map: book, track, and cancel rides |
| `History.php` | Ride history with filters, cancellation, and ratings |
| `Profile.php` | View/update profile and avatar |
| `Settings.php` | Account and notification settings, password change |
| `Report.php` | Submit reports and view their status |
| `driver_profile.php?driver_id=...` | Driver details and reviews |
| `Aboutus.php` | About page |

### Driver (`DriverDash/`)

| Route | Purpose |
| --- | --- |
| `driverdashboard.php` | Available/assigned rides, status updates, notifications |
| `Map.php` | Driver map and navigation |
| `History.php` | Completed/cancelled ride history |
| `Profile.php` | Profile, vehicle, license, and photo uploads |
| `Settings.php` | Driver preferences and password |
| `driver_report.php` | Report a passenger |

### Admin (`admin/`)

| Route | Purpose |
| --- | --- |
| `1admindashboard.php` | Dashboard statistics, charts, and recent bookings |
| `2adminusers.php` | Manage all user accounts, restrict or delete users |
| `3admindrivers.php` | Manage drivers, availability, and restrictions |
| `4adminsettings.php` | Admin profile and password |
| `5adminFareManagement.php` | Manage locations and route fares |
| `admin_reports.php` | Review and resolve user reports |
| `adminlagout.php` | Admin logout |

## Database

The code references these tables:

| Area | Tables |
| --- | --- |
| Users | `passengers`, `drivers`, `admins` |
| Rides | `ride_bookings`, `ride_invitations`, `fares`, `locations` |
| Driver data | `driver_vehicles`, `driver_preferences` *(auto-created)* |
| Notifications | `passenger_notifications`, `driver_notifications`, `admin_notifications` |
| Reports/moderation | `user_reports`, `report_actions`, `user_restrictions` |
| Authentication | `password_reset_tokens` |

Database settings are duplicated at the top of every page in two different styles:

- Passenger and driver pages use `$db_host`, `$db_name`, `$db_user`, `$db_pass`.
- Admin pages use `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` constants.

Changing the database connection currently requires editing every page.

## Authentication and sessions

- `LNS.php` authenticates against `passengers`, `drivers`, and `admins` with a `UNION` query and verifies passwords using `password_verify()`.
- Passwords are stored with `password_hash(..., PASSWORD_DEFAULT)`.
- After login, sessions contain:
  - Passengers/drivers: `user_id`, `user_email`, `user_name`, `user_type`
  - Admins: `admin_id`, `admin_email`, `admin_name`, `user_type`
- Restricted users are blocked at login and shown the restriction reason.
- Password-reset tokens are valid for one hour and deleted after use. The reset link is displayed in a modal rather than emailed.

## File uploads

Uploads are written at runtime and are excluded from version control:

- Passenger avatars: `1homepage/uploads/`
- Driver photos/licenses: `DriverDash/uploads/`
- Report evidence: `uploads/reports/` (created on demand)

The code creates missing upload directories automatically.

## Known issues and cleanup opportunities

- **Broken auth redirects:** pages inside `1homepage/`, `DriverDash/`, and `admin/` call `header("Location: LNS.php")`. Relative to those folders this points to a non-existent file. It should be `../LNS.php` or an absolute path.
- **Duplicated configuration:** database credentials, session guards, navigation, CSS, and JavaScript are copied into every page. Pages range from about 1,100 to 3,200 lines.
- **Inconsistent naming:** `1homepage`, `DriverDash`, numbered admin pages, `adminlagout.php`, and mixed `PascalCase`/`lowercase` filenames.
- **No schema dump or migrations:** rebuilding the database from this repository alone is not possible.
- **Upload path inconsistency:** report evidence is saved to the project-root `uploads/reports/`, but `admin/admin_reports.php` renders it relative to `admin/`.
- **No access control on uploads:** uploaded files are served directly by Apache.

## Suggested next steps

These are optional refactors, not required to run the app:

1. Add `database/goride.sql` with the full schema and seed data.
2. Extract shared bootstrap code into `config/database.php` and `includes/auth.php`.
3. Extract the repeated navigation/head/footer markup into `includes/` partials, then move inline CSS/JS into `assets/`.
4. Fix the subdirectory login redirects.
5. Standardize folder/file names (for example `passenger/`, `driver/`, `admin/`, and lowercase page names) and update links.
6. Add CSRF protection, upload MIME/type validation, and a security review of output escaping.
