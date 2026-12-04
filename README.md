# IRONCORE — Gym Management System

**A full-stack gym management application built to simplify membership administration, fitness class scheduling, bookings, and member management.**

IRONCORE is a web-based gym management system designed to provide a structured platform for both gym members and administrators. It combines a member-facing fitness website with an administrative dashboard for managing gym operations.

---

## Project Overview

IRONCORE provides a centralised system for managing gym memberships, fitness programs, trainers, class schedules, bookings, payments, and member activities.

The application features separate interfaces for members and administrators, with role-based access and database-driven functionality.

## Features

### Member Features
- User registration and authentication.
- Personalised member dashboard.
- Membership plan selection and subscription management.
- Membership upgrades.
- Payment status tracking and payment retries.
- Fitness class browsing and booking.
- Class booking cancellation.
- Notifications and membership updates.
- Password recovery and reset functionality.

### Administrator Features
- Administrative dashboard.
- Member management.
- Fitness class management.
- Trainer assignment.
- Class schedule management.
- Membership subscription management.
- Payment monitoring.
- Contact message management.
- Member notifications and subscription updates.

### Security and Application Features
- Role-based access control.
- Password hashing.
- CSRF protection for sensitive form submissions.
- PDO prepared statements.
- Login attempt protection.
- Session management.
- Apache security configuration.

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP | Backend development and application logic |
| PostgreSQL | Relational database management |
| PDO | Database connectivity |
| HTML5 | Application structure |
| CSS3 | Styling and responsive layouts |
| JavaScript | Client-side interactions |
| PHPMailer | Email functionality |
| Composer | PHP dependency management |
| Apache | Local web server |

## Database Architecture

IRONCORE uses PostgreSQL for persistent data storage.

The database includes the following core tables:

- Users
- Trainers
- Membership Plans
- Subscriptions
- Payments
- Fitness Classes
- Class Schedules
- Bookings
- Notifications
- Contact Messages
- Password Resets

Additional migration scripts are provided to synchronise database changes.

## Installation and Setup

### Prerequisites

Ensure you have the following installed:

- PHP with PDO PostgreSQL support.
- PostgreSQL.
- Apache web server (XAMPP can be used).
- Composer.

### 1. Clone the Repository

```bash
git clone https://github.com/Thadimoni/ironcore-gym-management.git
```

### 2. Move into the Project Directory

```bash
cd ironcore-gym-management
```

### 3. Install Dependencies

```bash
composer install
```

### 4. Configure the Database

Create a PostgreSQL database named `ironcore_db`.

Import the provided database schema:

```bash
psql -U YOUR_DB_USERNAME -d ironcore_db -f database/ironcore_schema.sql
```

Run the database migration:

```bash
psql -U YOUR_DB_USERNAME -d ironcore_db -f migrations/001_sync_schema.sql
```

### 5. Configure Application Credentials

Copy:

`config.local.example.php`

Rename the copy to:

`config.local.php`

Update the database credentials, application URL, and SMTP settings with your own configuration.

Keep `config.local.php` private. Never commit it to GitHub.

For local testing, demo payments can be enabled in the local configuration.

### 6. Run the Application

Place the project inside your Apache web root and access it through:

```text
http://localhost/IRONCORE/
```

Ensure the PostgreSQL service and Apache server are running.

### Docker Deployment

The Docker image reads database settings from `DB_HOST`, `DB_PORT`, `DB_NAME`,
`DB_USERNAME`, and `DB_PASSWORD`. Set `APP_BASE_URL` to the public site URL.
Optional SMTP settings use `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`,
`SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, and `SMTP_FROM_NAME`.
Demo payments remain disabled unless `DEMO_PAYMENTS` is explicitly set to
`true`. Keep secrets in deployment environment variables; local configuration
and Composer dependencies are excluded from the Docker build context.

## Payment Information

IRONCORE currently includes a demo payment processing flow for development and testing.

A live payment gateway integration is not included.

## Project Status

**Completed — Core application functionality implemented.**

## Author

**Olorunbukunmi Thaddeaus**

Software Engineering Graduate | Junior Frontend / Web Developer

- GitHub: [@Thadimoni](https://github.com/Thadimoni)
- LinkedIn: [Connect with me](https://www.linkedin.com/in/olorunbukunmi-thaddeaus-150100299/)

---

*IRONCORE — Push Your Limits. Build Your Strength.*