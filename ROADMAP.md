# MyPlanner – Development Roadmap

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
- [ ] Verify application database and dedicated database user
- [ ] Configure Nginx
- [ ] Configure Laravel scheduler
- [ ] Configure Samba
- [ ] Connect Windows development environment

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
- [x] Clean up Flutter configuration
- [x] Remove generated Flutter files from version control
- [x] Remove unused native desktop platform scaffolding
- [ ] Update README.md
- [ ] Create ROADMAP.md
- [ ] Update environment configuration template
- [ ] Install backend dependencies
- [ ] Configure Laravel environment
- [ ] Run database migrations
- [ ] Verify demo data seeding
- [ ] Run initial automated tests
- [ ] Review and commit repository cleanup

### Completion Criteria

- Reproducible local development environment
- Successful backend installation
- Successful database migrations
- No known Composer security advisories at the time of review
- Verified local backend connectivity
- Clean repository without unnecessary generated files

---

## Phase 1 – Security and Authorization

**Status: Planned – highest priority**

### Authentication

- [ ] Review Laravel Sanctum configuration
- [ ] Review registration and login endpoints
- [ ] Review token expiration and revocation
- [ ] Review frontend token storage
- [ ] Implement appropriate authentication rate limits
- [ ] Review logout behavior

### Authorization

- [ ] Define a consistent role and permission matrix
- [ ] Separate personal and group project permissions
- [ ] Implement centralized Laravel Policies and Gates
- [ ] Secure group management
- [ ] Secure member invitations and removal
- [ ] Prevent unauthorized role changes
- [ ] Prevent privilege escalation
- [ ] Protect the last group administrator
- [ ] Secure project management
- [ ] Secure Kanban column management
- [ ] Secure task and subtask operations
- [ ] Validate task and project assignments
- [ ] Prevent unauthorized cross-group access
- [ ] Prevent unauthorized cross-project access
- [ ] Secure comments and discussions
- [ ] Secure project templates and archived projects

### Files and Avatars

- [ ] Review existing public file storage
- [ ] Move private attachments to protected storage
- [ ] Implement authorized file downloads
- [ ] Implement authorized avatar access
- [ ] Validate upload size and file types
- [ ] Prevent unauthorized file deletion
- [ ] Review file handling across web and mobile

### API and Infrastructure

- [ ] Review all API endpoints
- [ ] Remove duplicate and unused routes
- [ ] Validate incoming requests consistently
- [ ] Review error responses and sensitive logging
- [ ] Review CORS configuration
- [ ] Review HTTPS requirements
- [ ] Verify database isolation
- [ ] Review server and filesystem permissions
- [ ] Review dependency security regularly

### Security Tests

- [ ] Authentication tests
- [ ] Group authorization tests
- [ ] Project authorization tests
- [ ] Task authorization tests
- [ ] Attachment authorization tests
- [ ] Privilege escalation tests
- [ ] Cross-group and cross-project isolation tests

### Completion Criteria

- Backend authorization enforced independently of the frontend
- No known unresolved critical authorization issues
- Protected private files
- Automated tests for permitted and forbidden operations
- Security review completed before external deployment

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

**Status: Planned**

### Shared Flutter Architecture

- [ ] Review existing Flutter dependencies
- [ ] Remove unnecessary dependencies
- [ ] Review platform-specific code
- [ ] Replace browser-only file handling where necessary
- [ ] Introduce centralized API configuration
- [ ] Remove hardcoded server addresses
- [ ] Review authentication storage across platforms
- [ ] Improve network error handling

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

### iOS

- [ ] Preserve iOS platform configuration
- [ ] Review iOS compatibility
- [ ] Review required permissions
- [ ] Configure iOS builds when macOS and Xcode are available
- [ ] Test on iOS devices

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

### Tasks

- [ ] Standardize task card dimensions
- [ ] Improve long-title wrapping
- [ ] Simplify task creation
- [ ] Remove the description field from the initial task creation dialog
- [ ] Simplify deadline selection
- [ ] Preserve optional planned start and end dates
- [ ] Introduce expandable advanced task scheduling
- [ ] Display scheduling buffers
- [ ] Warn about scheduling conflicts
- [ ] Compare task deadlines with project deadlines
- [ ] Allow subtask creation using Enter
- [ ] Improve task assignment
- [ ] Review recurring task behavior
- [ ] Test recurring task catch-up logic

### Recurring Task Improvements

- [ ] Separate recurrence start date, recurrence end date and task deadline
- [ ] Support recurring tasks with a future start date
- [ ] Copy subtasks into newly generated task instances
- [ ] Reset completion states for generated tasks
- [ ] Prevent duplicate instances during concurrent execution
- [ ] Improve recurrence generation performance
- [ ] Exclude archived projects from recurrence generation
- [ ] Support pausing and resuming recurring tasks
- [ ] Define behavior for missing calendar days
- [ ] Add automated tests for recurrence generation

### Task Lifecycle and Deadline Management

- [ ] Separate task workflow status from scheduling status
- [ ] Remove automatic task closure when deadlines are exceeded
- [ ] Review and remove unintended database writes during task retrieval
- [ ] Display overdue tasks without changing their workflow status
- [ ] Distinguish planned schedule delays from missed deadlines
- [ ] Introduce configurable upcoming deadline indicators
- [ ] Reserve `closed_incomplete` for intentionally discontinued tasks
- [ ] Require a reason when closing an incomplete task
- [ ] Record closure timestamp and responsible user
- [ ] Support reopening discontinued tasks
- [ ] Introduce task activity and change history
- [ ] Update dashboard statistics and progress calculations
- [ ] Ensure consistent behavior across Web, Android and external API integrations
- [ ] Add automated tests for task lifecycle and deadline behavior

### Collaboration

- [ ] Fix avatar display issues
- [ ] Improve comment presentation
- [ ] Add indicators for new comments
- [ ] Improve project and task discussions
- [ ] Improve attachment handling

### Dashboard

- [ ] Review statistical calculations
- [ ] Correct inconsistent time-based chart data
- [ ] Improve dashboard filtering
- [ ] Improve deadline and agenda presentation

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
- [ ] Expand Laravel unit tests
- [ ] Add MariaDB-specific integration tests
- [ ] Add Flutter unit tests
- [ ] Add Flutter widget tests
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