# MyPlanner

**Collaborative project and task management**

![License](https://img.shields.io/badge/license-MIT-blue)
![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20)
![Flutter](https://img.shields.io/badge/Flutter-02569B)
![Status](https://img.shields.io/badge/status-active%20development-orange)

## Overview

MyPlanner is an open-source project and task management application designed for individuals and teams.

It combines flexible Kanban boards, project organization, task scheduling, visual statistics, and collaboration tools in a single application.

The project uses a Laravel REST API and a shared Flutter frontend, with the goal of providing a consistent experience across web and mobile platforms.

## Features

### Project and Group Management

- Personal and collaborative projects
- Group and team management
- Group member invitations
- Admin, Product Owner, and Member roles
- Project assignment to groups
- Project archiving

### Task Management

- Flexible Kanban boards
- Drag-and-drop task and column management
- Automatic task status changes through Force Status columns
- Task readiness indicators
- Subtasks and progress tracking
- Deadline management
- Daily, weekly, and monthly recurring tasks
- Catch-up logic for missed recurring tasks

### Dashboard and Statistics

- Project and group filters
- Personal task overview
- Interactive pie and bar charts
- Task completion statistics
- Upcoming deadlines and agenda view

### Collaboration

- Project and task discussions
- File attachments
- User profiles and avatars

### User Interface

- Inline editing
- Centralized navigation
- Color-coded deadlines
- Visual task progress indicators

## Platform Support

| Platform | Status |
| --- | --- |
| Web | Existing application |
| Android | Planned native support |
| iOS | Planned native support |

The web application remains accessible through compatible desktop and mobile browsers.

Native desktop applications are currently outside the project scope.

## Screenshots

The following screenshots show the existing user interface before the planned redesign.

### Dashboard

![Dashboard](Screenshots/Dashboard.png)

### Kanban Board

![Kanban Board](Screenshots/ProjektDetailScreen.png)

### Kanban Columns

![Kanban Columns](Screenshots/KanbanSpalten.png)

### Group Management

![Group Management](Screenshots/Gruppenverwaltungscreen.png)

### Task Details

![Task Details](Screenshots/TaskDetailScreen.png)

### Project Information

![Project Information](Screenshots/ProjektInfoScreen.png)

### Discussions

![Discussions](Screenshots/Kommentare-chat.png)

### Archived Projects

![Archived Projects](Screenshots/ArchivierteProjekte.png)

## Technology Stack

### Backend

- PHP 8.4
- Laravel 13
- Laravel Sanctum
- REST API
- MariaDB
- Composer

### Frontend

- Flutter
- Dart
- Material and Cupertino components
- fl_chart
- HTTP client
- Cross-platform file and image handling libraries

### Development and Infrastructure

- Debian Linux
- Nginx
- PHP-FPM
- Git and GitHub
- Visual Studio Code
- Windows and Hyper-V development environment

## Project Structure

| Directory or file | Purpose |
| --- | --- |
| app/ | Backend application logic |
| bootstrap/ | Laravel application initialization |
| config/ | Backend configuration |
| database/ | Migrations, factories, and seeders |
| frontend/ | Flutter application |
| frontend/lib/ | Shared Flutter source code |
| frontend/android/ | Android platform configuration |
| frontend/ios/ | iOS platform configuration |
| frontend/web/ | Web platform configuration |
| public/ | Laravel public entry point |
| routes/ | API, web, and console routes |
| storage/ | Application storage and logs |
| tests/ | Automated backend tests |
| Screenshots/ | Application screenshots |
| AGENTS.md | AI-assisted development guidelines |
| ROADMAP.md | Project development roadmap |
| LICENSE | Project license |

## Getting Started

MyPlanner is currently under active development. The following instructions describe the intended local development setup.

### Requirements

- PHP 8.4 with the required PHP extensions
- Composer
- MariaDB
- Git
- A compatible Flutter SDK
- Android SDK for Android development
- macOS and Xcode for future iOS development

Node.js and npm are not required for the Laravel backend.

### Backend Setup

Clone the repository:

```bash
git clone https://github.com/wedel88/myplanner.git
cd myplanner
```

Install the PHP dependencies:

```bash
composer install
```

Create the local environment configuration:

```bash
cp .env.example .env
```

Create a dedicated MariaDB database and database user. Configure the database connection in the `.env` file.

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=myplanner
DB_USERNAME=myplanner
DB_PASSWORD=
```

Set the password to the password of your dedicated database user.

Generate an application key for a new installation:

```bash
php artisan key:generate
```

Run the database migrations:

```bash
php artisan migrate
```

For local development, Laravel can be started using:

```bash
php artisan serve
```

For a server-based installation, configure Nginx and PHP-FPM. The Nginx document root must point to the Laravel `public/` directory, never to the project root.

### Frontend Setup

From the repository root:

```bash
cd frontend
flutter pub get
flutter run -d chrome
```

The frontend API address must match the backend address.

Centralized, environment-specific API configuration is part of the planned cross-platform modernization.

Native Android and iOS builds are not yet considered release-ready.

### Task Scheduler

Recurring tasks require the Laravel scheduler.

On Linux, configure a cron entry to execute the scheduler every minute:

```cron
* * * * * cd /path/to/myplanner && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Replace the example path with the actual installation directory.

Run the scheduler using an appropriate application user rather than root.

## Development and Testing

### Backend

```bash
composer validate --strict
composer audit --locked
composer check-platform-reqs
php artisan test
vendor/bin/pint --test
```

### Frontend

```bash
cd frontend
flutter analyze
flutter test
```

Format Dart source code when required:

```bash
dart format lib test
```

Automated testing and test coverage are being expanded throughout development.

## Security

MyPlanner uses Laravel Sanctum for API authentication.

Server-side authorization, group and project access boundaries, input validation, and private file handling are being reviewed and improved.

The project follows these security principles:

- Authentication and authorization must be enforced by the backend.
- Database services must not be exposed directly to clients.
- Credentials and application secrets must not be committed to Git.
- Production environments must use HTTPS and disable debug output.
- Dependencies must be reviewed regularly for known vulnerabilities.
- Access to private files must be authorized.

MyPlanner is currently intended for controlled development environments. Public deployment is not recommended until the planned security review and authorization tests have been completed.

## Roadmap

The main development priorities are:

- Secure and maintainable development infrastructure
- Backend security and authorization
- Native Android support
- Cross-platform compatibility
- Functional improvements
- Responsive, Apple-inspired interface redesign
- Additional themes
- Local AI integration
- Automated testing and release preparation
- External software integrations and configurable API tokens

See [ROADMAP.md](ROADMAP.md) for the detailed development plan.

## Development Guidelines

AI-assisted development and project-specific engineering guidelines are documented in [AGENTS.md](AGENTS.md).

## Author

**Jakub Wedlarski**

GitHub: [@wedel88](https://github.com/wedel88)

## License

MyPlanner is licensed under the MIT License.

See [LICENSE](LICENSE) for details.