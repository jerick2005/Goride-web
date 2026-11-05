# GoRide

GoRide is a web-based ride-hailing system built with PHP and MySQL. It has three separate interfaces:

- **Passenger** — book rides, track drivers on a map, view history, manage a profile, and submit reports.
- **Driver** — accept and manage ride requests, update availability, manage a profile and documents, and report passengers.
- **Admin** — manage passengers, drivers, fares, locations, reports, and site settings.

## Tech stack

- **Backend:** PHP 8 (procedural, PDO)
- **Database:** MySQL / MariaDB, database name `goride`
- **Frontend:** Bootstrap 5, Font Awesome, jQuery, vanilla JavaScript (CDNs)
- **Maps:** Leaflet + OpenStreetMap (CDNs)

## Requirements

- XAMPP (Apache + MySQL + PHP 8.x) or an equivalent LAMP/WAMP stack
- PHP extensions: `pdo_mysql`, `fileinfo`, `session`
- Internet access for CDN assets and map tiles

## Quick start (XAMPP)

1. Place the project in the web root, for example `C:\xampp\htdocs\Goride`.
2. Start **Apache** and **MySQL** from the XAMPP control panel.
3. Import the database dump:
   ```powershell
   Get-Content database\goride.sql | C:\xampp\mysql\bin\mysql.exe -u root
   ```
   You can also import `database/goride.sql` through phpMyAdmin. The dump creates the `goride` database and replaces its tables, so back up any existing copy first.
4. Confirm the database settings in `config/database.php`:
   - Host: `127.0.0.1`
   - Database: `goride`
   - User: `root`
   - Password: *(empty by default)*
5. Make sure PHP can write to `uploads/` (it is created automatically on the first upload).
6. Open <http://localhost/Goride/>.

> The dump includes the current application data, including accounts, rides, messages, and reports. Keep the repository private if you keep this file committed.

## Directory structure

```text
Goride/
├── index.php                    # Public entry point: login, signup, password reset request
├── reset_password.php           # Token-based password reset
├── logout.php                   # Shared logout handler
├── config/
│   └── database.php             # Database constants and shared PDO connection
├── includes/
│   ├── bootstrap.php            # Common include for every page
│   ├── auth.php                 # Session and role guards
│   └── functions.php            # Path, URL, escaping, and redirect helpers
├── passenger/                   # Passenger interface
│   ├── dashboard.php
│   ├── map.php
│   ├── history.php
│   ├── profile.php
│   ├── settings.php
│   ├── report.php
│   ├── report-ajax.php
│   ├── driver-profile.php
│   └── about.php
├── driver/                      # Driver interface
│   ├── dashboard.php
│   ├── map.php
│   ├── history.php
│   ├── profile.php
│   ├── settings.php
│   ├── report.php
│   └── report-ajax.php
├── admin/                       # Administrator interface
│   ├── dashboard.php
│   ├── users.php
│   ├── drivers.php
│   ├── settings.php
│   ├── fares.php
│   ├── reports.php
│   └── report-ajax.php
├── assets/
│   └── images/                  # Logos, branding, and sample profile images
├── database/
│   └── goride.sql               # Full database dump: schema, data, and views
├── uploads/                     # Runtime uploads (not tracked by Git)
│   ├── passengers/              # Passenger profile images
│   ├── drivers/                 # Driver profile images and licenses
│   └── reports/                 # Report evidence
└── README.md
```

## Main routes

### Public

| Route | Purpose |
| --- | --- |
| `index.php` | Login, signup, and password-reset request |
| `reset_password.php?token=...` | Set a new password using a reset token |
| `logout.php` | End the current session and return to the login page |

### Passenger (`passenger/`)

| Route | Purpose |
| --- | --- |
| `dashboard.php` | Nearby drivers, fare estimate, booking, notifications |
| `map.php` | Map-based booking, tracking, and cancellation |
| `history.php` | Ride history, filters, cancellation, and ratings |
| `profile.php` | View and update profile and avatar |
| `settings.php` | Account, notification, and password settings |
| `report.php` | Submit reports and review their status |
| `report-ajax.php` | AJAX endpoint for report details |
| `driver-profile.php?driver_id=...` | Driver details and reviews |
| `about.php` | About page |

### Driver (`driver/`)

| Route | Purpose |
| --- | --- |
| `dashboard.php` | Ride requests, accept/reject, start/complete, notifications |
| `map.php` | Driver map and navigation |
| `history.php` | Completed and cancelled ride history |
| `profile.php` | Profile, vehicle, license, and photo uploads |
| `settings.php` | Driver preferences and password |
| `report.php` | Report a passenger |
| `report-ajax.php` | AJAX endpoint for report details |

### Admin (`admin/`)

| Route | Purpose |
| --- | --- |
| `dashboard.php` | Statistics, charts, and recent bookings |
| `users.php` | Manage passenger and admin accounts |
| `drivers.php` | Manage drivers, availability, and restrictions |
| `settings.php` | Admin profile and password |
| `fares.php` | Manage locations and route fares |
| `reports.php` | Review and resolve user reports |
| `report-ajax.php` | AJAX endpoint for report details |

## Database

The full dump is in `database/goride.sql` and includes the core tables, current data, and the `driver_reports_view` and `passenger_reports_view` views.

Main table groups:

| Area | Tables |
| --- | --- |
| Users | `passengers`, `drivers`, `admins` |
| Rides | `ride_bookings`, `ride_invitations`, `fares`, `locations`, `payments`, `ratings` |
| Driver data | `driver_vehicles`, `driver_preferences` |
| Notifications | `passenger_notifications`, `driver_notifications`, `admin_notifications` |
| Reports and moderation | `user_reports`, `report_actions`, `user_restrictions` |
| Authentication | `password_reset_tokens`, `password_resets` |

All database access goes through the shared PDO connection in `config/database.php`. To change environments, edit the `DB_*` constants in that one file.

## Authentication and sessions

- `index.php` authenticates passengers, drivers, and admins and verifies passwords with `password_verify()`.
- Passwords are stored with `password_hash(..., PASSWORD_DEFAULT)`.
- Sessions contain:
  - Passengers/drivers: `user_id`, `user_email`, `user_name`, `user_type`
  - Admins: `admin_id`, `admin_email`, `admin_name`, `user_type`
- Role pages call `require_passenger()`, `require_driver()`, or `require_admin()` from `includes/auth.php`.
- Restricted users are blocked at login and shown the restriction reason.
- Password-reset tokens are valid for one hour and deleted after use. The reset link is displayed in a modal instead of being emailed.

## File uploads

All user-generated files live under `uploads/`:

| Type | Location |
| --- | --- |
| Passenger profile images | `uploads/passengers/` |
| Driver profile images and licenses | `uploads/drivers/` |
| Report evidence | `uploads/reports/` |

The directories are created on demand. Files are stored in the database as project-relative paths (for example `uploads/passengers/profile_...jpg`) and rendered with `media_url()` from `includes/functions.php`.

`uploads/` is excluded from version control. The application still needs write permission on it at runtime.

## Development notes

- `includes/bootstrap.php` starts the session, loads the database, helpers, and authorization guards.
- `includes/functions.php` provides `base_path()`, `app_base_url()`, `app_url()`, `media_url()`, `redirect()`, and `e()`.
- Page markup, styles, and scripts are still embedded in each page. Extracting shared layouts and moving inline CSS/JS into `assets/` are optional follow-up refactors.
- There is no migration system. Update `database/goride.sql` or apply schema changes manually when the database changes.

## Known issues

- No CSRF protection on forms.
- Uploaded files are served directly by Apache; there is no access control on the uploads directory.
- Some upload validation trusts the browser-supplied MIME type.
- Admin and driver pages contain large inline CSS/JS blocks.

## Security

Before deploying publicly:

1. Change the default database credentials and do not commit real secrets.
2. Create a dedicated database user instead of `root`.
3. Serve uploads through a controller or restrict executable file types.
4. Add CSRF tokens to state-changing forms.
5. Review output escaping and upload validation.
