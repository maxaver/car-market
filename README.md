# Car Market

A full-stack automotive marketplace built with Laravel, Vue.js and Inertia.js, designed to demonstrate modern web application development, transactional business logic and production deployment.

Car Market provides a responsive platform for browsing vehicles, managing listings, submitting purchase offers and managing the vehicle sales lifecycle.

**[Explore the live application](https://car-market.maver.ca)**

> Car Market is a portfolio demonstration. Vehicle listings are fictional, prices are illustrative, and vehicle photography is AI-generated. No actual vehicle sales or financial transactions take place.

![Car Market homepage](docs/screenshots/homepage.webp)

## Key Features

### Vehicle Marketplace

- Responsive vehicle catalogue with price-range filtering and pagination.
- Vehicle detail pages with interactive image galleries and specifications.
- Payment estimator with adjustable interest rates and financing terms.
- Public browsing without requiring an account.

### Buyer Experience

- Account registration, authentication and email verification.
- Vehicle purchase offer submission.
- Server-side validation of offer eligibility.
- Protection against duplicate offers and offers on owned vehicles.

### Seller Experience

- Dedicated vehicle management dashboard.
- Vehicle creation, editing, soft deletion and restoration.
- Multiple vehicle image uploads and image management.
- Listing sorting, filtering and pagination.
- Offer management and acceptance.
- Database and email notifications for incoming offers.
- Automatic removal of sold vehicles from the public marketplace.

## Application Screenshots

### Vehicle Catalogue

![Vehicle catalogue with price filters and responsive vehicle cards](docs/screenshots/vehicle-catalogue.webp)

### Vehicle Details and Payment Estimator

![Vehicle detail page with image gallery, offer interface and payment estimator](docs/screenshots/vehicle-detail.webp)

### Seller Dashboard

![Authenticated seller dashboard with vehicle management controls](docs/screenshots/seller-dashboard.webp)

### Mobile Experience

<img src="docs/screenshots/mobile-catalogue.webp" alt="Responsive mobile vehicle catalogue" width="320">

## Engineering Highlights

### Transactional Offer Lifecycle

Offer submission and acceptance use database transactions, row-level locking and database-level uniqueness constraints to protect data integrity under concurrent requests.

Accepting an offer atomically updates the selected offer, marks the vehicle as sold and rejects remaining pending offers.

### Ownership-Based Authorization

Server-side authorization restricts vehicle management, image management and offer acceptance to the appropriate resource owner.

Email verification, request validation and rate limiting provide additional protection for sensitive application workflows.

### Vehicle Image Management

Image uploads enforce file-type, size and batch limits. The implementation coordinates database records with filesystem operations and includes cleanup mechanisms for failed uploads.

Image access also respects vehicle ownership and listing lifecycle rules.

### Resilient Email Delivery

The registration workflow preserves newly created accounts when verification email delivery fails, allowing users to request another verification email.

Offer notifications are persisted before email delivery is attempted, reducing the impact of external email transport failures on core application functionality.

### Responsive and Accessible Interfaces

The interface uses reusable Vue components, responsive layouts, semantic navigation, visible keyboard focus indicators, labeled controls and navigation focus management.

Accessibility considerations are integrated throughout the application.

## Technology Stack

| Layer                  | Technologies                                        |
| ---------------------- | --------------------------------------------------- |
| Backend                | PHP 8.5, Laravel 13, Eloquent ORM                   |
| Frontend               | Vue 3, Inertia.js, Tailwind CSS 4, TypeScript       |
| Database               | MariaDB, SQLite for automated testing               |
| Build Tooling          | Node.js 22, Vite, Vite Plus                         |
| Email                  | Laravel Mail, Resend, Mailpit for local development |
| Infrastructure         | Docker, Docker Compose, PHP-FPM, Nginx, Caddy       |
| Testing                | Pest, PHPUnit, Node.js Test Runner                  |
| Code Quality           | PHPStan, Larastan, Laravel Pint, vue-tsc            |
| Continuous Integration | GitHub Actions                                      |

## Application Architecture

Car Market uses a Laravel monolith with an Inertia.js-powered Vue frontend, combining server-side routing, authentication and authorization with a reactive client-side user experience.

```mermaid
flowchart TD
    Browser["Browser · Vue 3 / Inertia.js"]
    Caddy["Caddy · HTTPS Reverse Proxy"]
    Nginx["Nginx"]
    Laravel["PHP-FPM · Laravel"]
    Database[("MariaDB")]
    Storage[("Persistent Image Storage")]
    Email["Resend · Email Delivery"]

    Browser <-->|HTTPS| Caddy
    Caddy <--> Nginx
    Nginx <--> Laravel
    Laravel <--> Database
    Laravel <--> Storage
    Laravel --> Email
```

The production application runs on a Linux VPS using containerized application, web server and database services. Caddy provides HTTPS termination and reverse proxying, while persistent storage preserves database records and uploaded vehicle images.

## Testing and Quality Assurance

The project includes automated tests covering critical application behavior:

- Authentication, registration and email verification.
- Vehicle creation, modification, deletion and restoration.
- Ownership-based authorization.
- Public catalogue filtering and sold-vehicle visibility.
- Image upload validation and access control.
- Offer submission, acceptance and business rule enforcement.
- Notification persistence and management.
- Database concurrency and transaction rollback behavior.
- Frontend payment calculations and navigation focus management.

Development quality tooling includes Larastan static analysis at level 7, Laravel Pint, frontend checks and Vue type checking.

GitHub Actions provides continuous integration for pushes to the main branch and pull requests, running automated tests and configured code quality checks.

A separate MariaDB concurrency test suite exercises database locking and transactional behavior beyond the standard SQLite-based test environment.

## Technical Documentation

Additional documentation provides insight into selected engineering decisions and verification procedures:

- [Product overview](PRODUCT.md)
- [Design direction](DESIGN.md)
- [Database concurrency testing](docs/concurrency-testing.md)
- [Image upload constraints](docs/image-uploads.md)
- [Application accessibility review](docs/application-accessibility-review.md)

## About This Project

Car Market is an independent software engineering portfolio project demonstrating the complete application lifecycle, from product design and full-stack implementation to automated testing, responsive interface development and production deployment.

The project emphasizes maintainability, data integrity, secure resource management and practical user experience.

**Developed by Max Averbach.**
