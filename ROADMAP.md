# MyPlanner – Development Roadmap
**Last updated: December 23, 2026**

## Current Development Status

- Current focus: Phase 1 – Security and Authorization
- Latest completed milestone: Task lifecycle and recurrence foundations (Phase 1.10A)
- Resource authorization milestones: 8 of 8 completed
- Next milestone: Phase 1.10B – Lifecycle finalization and Flutter integration
- Backend test suite: 407 passing tests, 1,440 assertions
- Frontend test suite: 6 passing tests
- Flutter static analysis: No issues found at the previous verified milestone
- Development platform: Debian with Laravel and Flutter Web
- Android and iOS builds remain pending

Completed checklist items describe the implemented and tested
scope, not a complete independent security audit.

## Vision

MyPlanner aims to become a secure, lightweight, and intuitive project and task management application for individuals and teams.

The application should provide a consistent experience across web, Android, and eventually iOS, with a modern, responsive, Apple-inspired interface.

## Development Priorities

1. Security and privacy
2. Correctness and stability
3. Maintainability
4. Cross-platform compatibility
5. Usability and accessibility
6. Performance
7. Additional functionality

Security and stability take priority over new features.

This roadmap describes planned development rather than guaranteed release dates.

---

## Phase 0 – Development Environment and Repository Cleanup

**Status: In progress**

### Infrastructure

- [x] Set up Debian development environment
- [x] Configure Hyper-V networking
- [x] Configure isolated development network
- [x] Configure firewall
- [x] Configure SSH access
- [x] Connect Visual Studio Code through Remote SSH
- [x] Install PHP 8.4 and PHP-FPM
- [x] Install MariaDB
- [x] Secure MariaDB
- [x] Install Composer and Git
- [x] Create project directory and permissions
- [x] Clone GitHub repository
- [x] Verify application database and dedicated database user
- [x] Configure Nginx
- [ ] Configure Laravel scheduler
- [x] Configure Samba
- [x] Connect Windows development environment
- [x] Install Flutter SDK on Debian
- [x] Configure remote Flutter Web development
- [x] Verify backend connectivity from Flutter Web
- [x] Establish Debian as the primary development environment
- [x] Configure dedicated database credentials
- [x] Configure restricted application filesystem permissions

### Repository

- [x] Create repository cleanup branch
- [x] Move MIT license to repository root
- [x] Remove duplicate AI instruction files
- [x] Remove obsolete Windows scheduler script
- [x] Remove unused Laravel frontend assets
- [x] Remove Vite and npm configuration
- [x] Clean up Composer configuration
- [x] Remove unnecessary development dependencies
- [x] Update vulnerable Composer dependencies
- [x] Complete Composer security audit
- [x] Update AGENTS.md
- [x] Define German code documentation and comment guidelines
- [x] Clean up Flutter configuration
- [x] Remove generated Flutter files from version control
- [x] Remove unused native desktop platform scaffolding
- [ ] Update README.md
- [x] Create ROADMAP.md
- [x] Update environment configuration template
- [x] Install backend dependencies
- [x] Configure Laravel environment
- [x] Run database migrations
- [x] Verify demo data seeding
- [x] Run initial automated tests
- [x] Review and commit repository cleanup
- [x] Consolidate database migrations for fresh installations
- [x] Create fictional demonstration data
- [x] Restrict demo seeding to development and testing
- [x] Configure isolated SQLite test databases
- [x] Clean generated files from repository history
- [x] Scan repository history for exposed secrets
- [x] Synchronize cleaned repository with the main branch

### Completion Criteria

- Reproducible local development environment
- Successful backend installation
- Successful database migrations
- No known Composer security advisories at the time of review
- Verified local backend connectivity
- Clean repository without unnecessary generated files

---

## Phase 1 – Security and Authorization

**Status: In progress – highest priority**

### Authentication

- [x] Review Laravel Sanctum configuration
- [x] Review registration and login endpoints
- [x] Review token expiration and revocation
- [x] Review frontend token storage
- [x] Implement appropriate authentication rate limits
- [x] Review logout behavior
- [x] Correct frontend logout token handling
- [x] Verify server-side token revocation during logout
- [x] Verify expired and revoked token handling
- [ ] Review secure token storage for native mobile platforms
- [x] Enforce a minimum password length of six characters
- [x] Introduce reusable bcrypt password validation
- [x] Reject passwords exceeding 72 UTF-8 bytes
- [x] Reject null bytes in passwords
- [x] Normalize email addresses during registration and profile updates
- [x] Support case-insensitive email login
- [x] Configure application token expiration to 30 days by default
- [x] Require the current password for credential changes
- [x] Revoke all user tokens after email or password changes
- [x] Coordinate login and credential changes using database transactions
- [x] Verify authentication during Flutter application startup
- [x] Handle authentication service availability errors
- [x] Schedule expired Sanctum token pruning
- [x] Verify authentication and profile workflows in Flutter Web
- [ ] Replace transitional SharedPreferences token storage
- [ ] Centralize expired token handling during active application sessions
- [ ] Verify concurrent authentication and profile updates on MariaDB
- [ ] Review email uniqueness for existing accounts and concurrent requests
- [ ] Review authentication timing differences and account enumeration
- [ ] Review already authenticated requests during token revocation
- [ ] Activate and verify scheduled expired token pruning

### Authorization

- [x] Define a consistent role and permission matrix
- [x] Separate personal and group project permissions
- [x] Implement centralized Laravel Policies and Gates
- [x] Secure group management
- [x] Secure member invitations and removal
- [x] Prevent unauthorized role changes
- [x] Prevent privilege escalation
- [x] Protect the last group administrator
- [x] Secure project management
- [x] Secure Kanban column management
- [x] Secure task and subtask operations
- [x] Validate task and project assignments
- [x] Prevent unauthorized cross-group access
- [x] Prevent unauthorized cross-project access
- [x] Secure comments and discussions
- [x] Secure project templates and archived projects
- [x] Restrict resource queries to authorized projects
- [x] Enforce task status permissions
- [x] Prevent unauthorized task reassignment
- [x] Protect Kanban moves against status permission bypasses
- [x] Restrict comment editing and deletion to authorized authors
- [x] Revoke resource access after membership removal
- [ ] Review remaining task lifecycle authorization side effects
- [ ] Align frontend action visibility with backend permissions

### Files and Avatars

- [x] Review existing public file storage
- [x] Move private attachments to protected storage
- [x] Implement authorized file downloads
- [x] Implement authorized avatar access
- [ ] Validate upload size and file types
- [x] Prevent unauthorized file deletion
- [ ] Review file handling across web and mobile
- [x] Move existing project, task and comment attachments to private storage
- [x] Move existing avatars to private storage
- [x] Protect attachment downloads with Laravel Sanctum
- [x] Protect avatar uploads and downloads with Laravel Sanctum
- [x] Introduce a configurable attachment upload limit of 20 MiB
- [x] Store attachment MIME type and file size metadata
- [x] Validate avatar file types, size and image dimensions
- [x] Restrict avatar updates to the authenticated user
- [x] Remove replaced avatar files
- [x] Prevent access to unassigned avatar files
- [x] Prevent avatar access outside the permitted directory
- [x] Disable public access to existing private files
- [x] Verify authenticated attachment downloads in Flutter Web
- [x] Verify authenticated avatar display in Flutter Web
- [ ] Review avatar visibility between unrelated authenticated users
- [ ] Review concurrent avatar replacement and orphaned file cleanup
- [ ] Review attachment cleanup after parent resource deletion
- [ ] Review remaining public storage symlink requirements
- [ ] Review file content validation for general attachments

### API and Infrastructure

- [ ] Review all API endpoints
- [ ] Remove duplicate and unused routes
- [ ] Validate incoming requests consistently
- [ ] Review error responses and sensitive logging
- [ ] Review CORS configuration
- [ ] Review HTTPS requirements
- [x] Verify database isolation
- [ ] Review server and filesystem permissions
- [ ] Review dependency security regularly
- [x] Introduce centralized attachment storage configuration
- [x] Return JSON authentication errors for API requests
- [x] Protect private file responses against MIME sniffing
- [x] Disable caching of protected file responses
- [ ] Complete API route and request validation review

### Security Tests

- [x] Authentication tests
- [x] Profile security tests
- [x] Verify authentication using actual Sanctum bearer tokens
- [x] Pass 24 authentication tests with 74 assertions
- [x] Pass 18 profile security tests with 84 assertions
- [x] Group authorization tests
- [x] Project authorization tests
- [x] Task authorization tests
- [x] Attachment authorization tests
- [x] Privilege escalation tests
- [x] Cross-group and cross-project isolation tests
- [x] Container authorization tests
- [x] Subtask authorization tests
- [x] Comment authorization tests
- [x] Avatar security tests
- [x] Attachment upload validation tests
- [x] Avatar upload validation tests
- [x] Revoked membership access tests
- [x] Verify full backend regression suite after authorization changes
- [x] Dashboard authorization tests
- [ ] Task lifecycle security regression tests
### Dashboard Authorization

**Status: Completed – resource authorization scope**

- [x] Review all dashboard API endpoints
- [x] Restrict dashboard queries to authorized projects
- [x] Restrict task statistics to authorized resources
- [x] Restrict agenda and deadline data to authorized resources
- [x] Prevent information leakage through aggregated statistics
- [x] Validate chart range parameters
- [x] Verify access after group membership removal
- [x] Verify access after personal project sharing is revoked
- [x] Prevent project ownership from bypassing group permissions
- [x] Prevent direct project membership from bypassing group permissions
- [x] Correct hourly chart aggregation
- [x] Optimize chart database queries
- [x] Add automated dashboard authorization tests
- [x] Pass 30 dashboard tests with 117 assertions
- [ ] Review archived project and template visibility
- [x] Remove database writes triggered by task retrieval
- [ ] Introduce accurate task completion timestamps

### Completion Criteria

- Backend authorization enforced independently of the frontend
- No known unresolved critical authorization issues
- Protected private files
- Automated tests for permitted and forbidden operations
- Security review completed before external deployment

### Phase 1.10A – Task Lifecycle and Recurrence Foundations

**Status: Backend foundations implemented and tested – December 23, 2026**

- [x] Remove legacy `planned_end_at` from the backend
- [x] Replace TaskObserver with TaskLifecycleService
- [x] Introduce independent overdue status
- [x] Create protected cancellation history comments
- [x] Support date-only and time-specific scheduling
- [x] Normalize scheduled timestamps to UTC
- [x] Separate project deadlines from task deadlines
- [x] Implement recurrence processing with downtime recovery
- [x] Limit recurrence catch-up to 31 calendar days per series and run
- [x] Support fixed monthly dates and actual month-end recurrence
- [x] Support leap years and daylight saving time
- [x] Support optional recurrence end dates
- [x] Exclude archived, completed and template projects from automatic processing
- [x] Update backend dashboard statistics
- [x] Modernize demo seeders and demo account credentials
- [x] Add 22 lifecycle tests
- [x] Add 21 recurrence tests
- [x] Pass 407 backend tests with 1,440 assertions

### Phase 1.10B – Lifecycle Finalization and Frontend Integration

**Status: Pending**

- [ ] Implement authorized project completion and reopening actions
- [ ] Finalize recurrence changes, extensions and reactivation rules
- [ ] Review forced Kanban statuses for generated tasks
- [ ] Review recurring task assignments after membership removal
- [ ] Verify cancellation history protection through API endpoints
- [ ] Prevent recurrence cursor updates from affecting completion statistics
- [ ] Review date handling across SQLite and MariaDB
- [ ] Update Flutter task scheduling and status handling
- [ ] Implement a reusable cancellation dialog
- [ ] Display project deadline conflicts as non-blocking warnings
- [ ] Update dashboard charts and task cards
- [ ] Rebuild the development database with updated demo data
- [ ] Configure and activate the Laravel scheduler
- [ ] Verify scheduler recovery after abrupt server shutdown
- [ ] Verify concurrent recurrence generation on MariaDB
- [ ] Perform end-to-end lifecycle testing

**Development note:** Phase 1.10 remains open.
Backend foundations are tested, but frontend integration,
database migration and scheduler activation remain pending.
The current milestone is a development checkpoint, not a release.

### API Tokens and External Integrations

- [ ] Define granular API token abilities
- [ ] Separate application authentication from integration token management
- [ ] Implement personal access token creation
- [ ] Implement token expiration and revocation
- [ ] Enforce token abilities and backend authorization
- [ ] Prevent token-based privilege escalation
- [ ] Evaluate project-scoped and group-scoped tokens
- [ ] Implement API rate limiting
- [ ] Implement integration activity logging without exposing secrets
- [ ] Add API token management to user settings
- [ ] Display token creation and last usage dates
- [ ] Introduce API versioning
- [ ] Create OpenAPI documentation
- [ ] Provide external integration examples
- [ ] Add API token security tests
- [ ] Verify access revocation after group membership changes

---

## Phase 2 – Cross-platform Modernization

**Status: In progress – initial shared architecture improvements**

### Shared Flutter Architecture

- [ ] Review existing Flutter dependencies
- [ ] Remove unnecessary dependencies
- [ ] Review platform-specific code
- [x] Replace browser-only file handling where necessary
- [x] Introduce centralized API configuration
- [x] Remove hardcoded server addresses
- [ ] Review authentication storage across platforms
- [ ] Improve network error handling
- [x] Introduce authenticated attachment download service
- [x] Replace browser-specific attachment download calls
- [x] Introduce authenticated avatar loading service
- [x] Introduce reusable authenticated avatar widget
- [ ] Review asynchronous widget lifecycle handling
- [ ] Prevent duplicate upload and submission requests
- [ ] Introduce authenticated image caching with proper invalidation
- [x] Extract the roadmap dialog into a dedicated widget
- [x] Separate dashboard and roadmap dialog responsibilities
- [x] Replace deprecated color opacity methods in dashboard widgets
- [x] Verify static analysis of modified dashboard and profile files
- [x] Replace remaining deprecated color opacity methods
- [x] Resolve reported asynchronous BuildContext warnings
- [x] Remove unused frontend code reported by static analysis
- [x] Pass full Flutter static analysis without issues
- [x] Introduce automated Flutter authentication tests

### Android

- [ ] Configure Android application identity
- [ ] Configure Android network permissions
- [ ] Review Android SDK and Gradle configuration
- [ ] Implement compatible file uploads and downloads
- [ ] Verify image selection and cropping
- [ ] Verify authentication
- [ ] Verify navigation and back-button behavior
- [ ] Test on physical Android devices
- [ ] Generate development APK
- [ ] Prepare release signing
- [ ] Generate release APK and AAB

### Web

- [ ] Preserve existing web functionality
- [ ] Review browser compatibility
- [ ] Review responsive browser layouts
- [ ] Verify file handling and authentication
- [ ] Verify production web build
- [x] Verify Flutter Web development build on Debian
- [x] Verify protected attachment downloads in the browser
- [x] Verify avatar uploads and authenticated image display

### iOS

- [ ] Preserve iOS platform configuration
- [ ] Review iOS compatibility
- [ ] Review required permissions
- [ ] Configure iOS builds when macOS and Xcode are available
- [ ] Test on iOS devices
### Cross-platform Avatar Processing

- [ ] Introduce interactive avatar cropping
- [ ] Allow manual image positioning and zoom
- [ ] Use a square crop with circular avatar presentation
- [ ] Standardize avatar output dimensions
- [ ] Evaluate JPEG and WebP as normalized output formats
- [ ] Evaluate HEIC and HEIF input compatibility
- [ ] Normalize image orientation
- [ ] Remove unnecessary image metadata
- [ ] Verify image processing on Web and Android
- [ ] Preserve future iOS compatibility

### Completion Criteria

- Shared Flutter codebase for web and Android
- No unnecessary browser-only dependencies in shared code
- Configurable backend connection
- Successful web and Android builds

---

## Phase 3 – Functional Improvements

**Status: Planned**

### Projects and Kanban

- [ ] Automatically create a default column for new projects
- [ ] Improve project grid layout
- [ ] Add pinned projects
- [ ] Improve project card views
- [ ] Improve project sidebar navigation
- [ ] Improve archived project handling
- [ ] Support project completion independently of archiving
- [ ] Display a completion stamp and completion date on project cards
- [ ] Support reopening completed projects

### Tasks

- [ ] Standardize task card dimensions
- [ ] Improve long-title wrapping
- [ ] Simplify task creation
- [ ] Remove the description field from the initial task creation dialog
- [ ] Simplify deadline selection
- [ ] Support optional planned start and task deadline with optional times
- [ ] Introduce expandable advanced task scheduling
- [ ] Display scheduling buffers
- [ ] Warn about scheduling conflicts
- [ ] Compare task deadlines with project deadlines
- [ ] Allow subtask creation using Enter
- [ ] Improve task assignment
- [ ] Display assigned user avatars on task cards
- [ ] Provide initials as an avatar fallback
- [ ] Review recurring task behavior
- [x] Test recurring task catch-up logic

### Recurring Task Improvements

- [x] Separate recurrence start date, recurrence end date and task deadline
- [x] Support recurring tasks with a future start date
- [x] Copy subtasks into newly generated task instances
- [x] Reset completion states for generated tasks
- [ ] Prevent duplicate instances during concurrent execution
- [ ] Improve recurrence generation performance
- [x] Exclude archived projects from recurrence generation
- [ ] Support pausing and resuming recurring tasks
- [x] Define behavior for missing calendar days
- [x] Add automated tests for recurrence generation

### Task Lifecycle and Deadline Management

- [x] Introduce an independent overdue task status
- [x] Remove automatic task closure when deadlines are exceeded
- [x] Remove observer-based database writes during task retrieval
- [x] Remove global overdue task updates from the task index endpoint
- [x] Move automatic planned-start transitions to scheduled processing
- [x] Preserve automatic transition to in-progress at the planned start time
- [x] Ensure task retrieval does not modify workflow status
- [ ] Display the independent overdue status in Flutter
- [ ] Distinguish planned schedule delays from missed deadlines
- [ ] Introduce configurable upcoming deadline indicators
- [x] Reserve `closed_incomplete` for intentionally discontinued tasks
- [x] Require a reason when closing an incomplete task
- [x] Record closure timestamp and responsible user
- [ ] Support reopening discontinued tasks
- [ ] Introduce task activity and change history
- [ ] Update dashboard statistics and progress calculations
- [ ] Ensure consistent behavior across Web, Android and external API integrations
- [x] Add automated tests for task lifecycle and deadline behavior

### Collaboration

- [x] Fix avatar display issues
- [ ] Improve comment presentation
- [ ] Display unread comment indicators on project and task cards
- [ ] Track unread comments per user across devices
- [ ] Improve project and task discussions
- [ ] Improve attachment handling
- [ ] Add protected inline image previews
- [ ] Add protected PDF previews
- [ ] Improve attachment metadata presentation
- [ ] Display upload progress and meaningful upload errors
- [ ] Align attachment actions with backend permissions
### Automatic Refresh and Real-time Synchronization

- [ ] Introduce centralized background refresh handling
- [ ] Refresh affected views after successful data mutations
- [ ] Synchronize changes between authenticated clients
- [ ] Evaluate authenticated real-time communication
- [ ] Enforce authorization for real-time subscriptions
- [ ] Update project and Kanban views automatically
- [ ] Update tasks and subtasks automatically
- [ ] Update comments and attachments automatically
- [ ] Update dashboard statistics automatically
- [ ] Preserve scroll positions and unsaved user input
- [ ] Avoid unnecessary full-screen loading indicators
- [ ] Handle connection loss and automatic reconnection
- [ ] Prevent duplicate events and unnecessary API requests
- [ ] Verify synchronization across Web and Android
- [x] Prepare dashboard data loading for silent background refresh
- [x] Reset dashboard filters when resource access is removed
- [ ] Prevent overlapping background requests
- [ ] Refresh data in already opened dialogs

### Dashboard

- [ ] Review statistical calculations
- [ ] Correct inconsistent time-based chart data
- [ ] Improve dashboard filtering
- [ ] Improve deadline and agenda presentation
- [x] Correct overlapping categories in the task distribution chart
- [x] Align frontend and backend monthly chart periods
- [x] Correct backend hourly chart calculations

### Locations and Geographic Features

- [ ] Add optional locations to tasks and projects
- [ ] Support location names and street addresses
- [ ] Support geographic coordinates
- [ ] Display locations on an interactive map
- [ ] Open locations in external navigation applications
- [ ] Support location-based events and appointments
- [ ] Evaluate map providers and privacy requirements
- [ ] Ensure Web, Android and future iOS compatibility

---

## Phase 4 – UI and UX Redesign

**Status: Planned**

### Design System

- [ ] Establish a consistent Apple-inspired visual language
- [x] Define Apple-inspired responsive design as a requirement for new UI components
- [ ] Gradually modernize existing UI components during functional changes
- [ ] Combine suitable Material and Cupertino components
- [ ] Define centralized typography
- [ ] Define spacing and layout rules
- [ ] Define consistent corner radii
- [ ] Define reusable color tokens
- [ ] Standardize buttons, cards, dialogs, and input fields
- [ ] Introduce subtle and purposeful animations

### Responsive Layouts

- [ ] Define smartphone, tablet, and desktop layouts
- [ ] Improve mobile navigation
- [ ] Improve Kanban usability on smartphones
- [ ] Improve task detail layouts
- [ ] Prevent layout overflow
- [ ] Support touch, mouse, and keyboard interaction
- [ ] Improve accessibility

### Dashboard and Charts

- [ ] Redesign dashboard cards
- [ ] Optimize charts for small screens
- [ ] Improve chart labels and legends
- [ ] Improve touch interaction
- [ ] Improve chart readability
- [ ] Adapt chart layouts to available screen width

### Themes

- [ ] Light theme
- [ ] Dark theme
- [ ] Ocean theme
- [ ] Forest theme
- [ ] Centralized theme management
- [ ] Persistent theme selection
- [ ] System theme support

### Completion Criteria

- Consistent visual language
- Responsive layouts across supported screen sizes
- Readable charts on smartphones
- Reusable components
- Accessible and intuitive navigation

---

## Phase 5 – Local AI Integration

**Status: Planned / experimental**

### Infrastructure

- [ ] Evaluate local language models
- [ ] Evaluate Ollama or suitable alternatives
- [ ] Evaluate hardware and memory requirements
- [ ] Define backend integration
- [ ] Implement configurable model selection

### Potential Features

- [ ] Task description assistance
- [ ] Subtask suggestions
- [ ] Project summaries
- [ ] Task prioritization assistance
- [ ] Natural-language project queries

### Security and Privacy

- [ ] Enforce existing project permissions
- [ ] Prevent unauthorized access to project data
- [ ] Review prompt injection risks
- [ ] Avoid exposing credentials and sensitive information
- [ ] Require user confirmation before AI-generated changes
- [ ] Define resource and request limits

AI functionality must remain optional. MyPlanner must remain fully usable without an AI service.

---

## Phase 6 – Quality Assurance and Release

**Status: Planned**

### Testing

- [ ] Expand Laravel feature tests
- [x] Establish automated backend regression testing
- [x] Verify database migrations and demo data
- [x] Verify group, project and container authorization
- [x] Verify task, subtask and comment authorization
- [x] Verify attachment and avatar security
- [x] Reach 322 passing backend tests with 1,180 assertions
- [x] Reach 364 passing backend tests with 1,338 assertions
- [x] Reach 407 passing backend tests with 1,440 assertions
- [x] Verify registration, login and token expiration
- [x] Verify profile credential changes and token revocation
- [x] Pass six automated Flutter tests
- [ ] Expand Laravel unit tests
- [ ] Add MariaDB-specific integration tests
- [x] Add initial Flutter unit tests
- [x] Add initial Flutter widget tests
- [ ] Add cross-platform integration tests
- [ ] Test responsive layouts
- [ ] Test recurring tasks
- [ ] Test file uploads and downloads
- [ ] Test authentication and authorization

### Performance

- [ ] Review database queries
- [ ] Review database indexes
- [ ] Prevent unnecessary API requests
- [ ] Optimize dashboard loading
- [ ] Optimize image handling
- [ ] Review application memory usage

### Deployment

- [ ] Prepare production Nginx configuration
- [ ] Configure HTTPS
- [ ] Configure production environment settings
- [ ] Define backup and restore procedures
- [ ] Verify scheduler operation
- [ ] Review logging and monitoring
- [ ] Prepare production web build

### Release Management

- [ ] Define application versioning
- [ ] Introduce changelog
- [ ] Prepare signed Android APK
- [ ] Prepare Android App Bundle
- [ ] Create GitHub releases
- [ ] Update documentation
- [ ] Update application screenshots
- [ ] Evaluate future iOS distribution

## Future Enhancements

- [ ] Gantt charts
- [ ] Project timeline visualization
- [ ] Workload and capacity planning
- [ ] AI-assisted task scheduling

---

## Continuous Maintenance

The following activities apply throughout all development phases:

- Review dependency security
- Maintain compatible stable dependencies
- Keep documentation accurate
- Review code quality
- Avoid unnecessary architectural complexity
- Maintain automated tests
- Protect user data
- Review changes before merging into the main branch

## Scope

Primary target platforms:

- Web
- Android

Future target platform:

- iOS

Native Windows, macOS, and Linux applications are currently outside the project scope.

## Roadmap Maintenance

This roadmap is a living document.

Tasks may be refined, reordered, or expanded as development progresses. Major architectural decisions and changes to the security model should be agreed upon before implementation.
