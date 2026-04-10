# Analytics Module Documentation

## Overview
A comprehensive data-driven analytics module for Laravel that ingests transactional data, performs aggregation, and presents interactive dashboards with role-based access control.

## Features

### 1. Data Ingestion & Aggregation
- **50,000+ Orders** seeded with realistic data
- **5,000 Customers** with business/individual types
- **500 Products** across 40+ categories
- **45,000+ Payments** with multiple methods
- Daily aggregate tables for fast reporting
- Background job processing for large datasets

### 2. Revenue Analytics
- **Total Revenue**: Daily, monthly, yearly breakdown
- **Revenue Growth**: Percentage vs previous period
- **Average Order Value (AOV)** tracking
- **Net Revenue**: After processing fees
- **Revenue by Payment Method**

### 3. Customer Analytics
- **New vs Returning Customers** breakdown
- **Top 10 Customers by Lifetime Value (LTV)**
- **Monthly Customer Retention Rate**
- **Cohort Analysis** (Admin only)
- **Customer Acquisition Metrics** (Admin only)
- **Customer Frequency Distribution**

### 4. Product Analytics
- **Top Selling Products** (20 items)
- **Category-wise Revenue Share**
- **Products with Declining Sales** (last 3 months)
- **Trending Products** (Admin only)
- **Inventory Turnover** (Admin only)
- **Product Performance Matrix** (Admin only)

### 5. Interactive Dashboard
- Real-time metrics display
- Interactive charts (Chart.js)
- Date range filtering
- Tab-based navigation
- CSV export functionality

## Role-Based Access Control

### Admin (Full Access)
- View all analytics
- Export data (any date range)
- Trigger data aggregation
- View sensitive customer data
- Access cohort analysis
- View inventory metrics

### Manager (Read-Only)
- View all analytics
- Export data (max 1 year range)
- **Cannot** trigger aggregation
- **Cannot** view sensitive customer data (emails masked)
- **Cannot** access cohort analysis
- **Cannot** view detailed inventory metrics

### Regular Users
- **No access** to analytics module

## Database Schema

### Core Tables
- `users` - System users with roles
- `customers` - Customer profiles
- `categories` - Product categories
- `products` - Product catalog
- `orders` - Order headers
- `order_items` - Order line items
- `payments` - Payment transactions

### Analytics Tables
- `analytics_daily_aggregates` - Pre-aggregated daily metrics
- `analytics_product_performance` - Product performance by date

## API Endpoints

### Dashboard
- `GET /analytics` - Dashboard view
- `GET /analytics/api/dashboard-summary` - Summary metrics
- `GET /analytics/api/realtime` - Real-time metrics

### Revenue
- `GET /analytics/api/revenue-metrics` - Revenue breakdown
- `GET /analytics/api/revenue-growth` - Growth analysis
- `GET /analytics/api/kpis` - Key performance indicators

### Customers
- `GET /analytics/api/customer-analytics` - Customer metrics

### Products
- `GET /analytics/api/product-analytics` - Product metrics

### Export
- `GET /analytics/api/export?type={type}` - Export reports

### Admin Only
- `POST /analytics/api/trigger-aggregation` - Trigger aggregation

## Usage

### Login Credentials
- **Admin**: admin@example.com / password
- **Manager**: manager@example.com / password

### Accessing Dashboard
1. Navigate to `/login`
2. Enter credentials
3. Redirected to `/analytics`

### Exporting Data
1. Select date range
2. Click "Export CSV"
3. File downloads automatically

## Architecture

### Repository Pattern
- `RevenueAnalyticsRepository` - Revenue queries
- `AdvancedCustomerAnalyticsRepository` - Customer analytics
- `AdvancedProductAnalyticsRepository` - Product analytics
- `OrderAnalyticsRepository` - Order metrics

### Service Layer
- `MetricsCalculator` - KPI and metric calculations
- `AggregationService` - Data aggregation logic
- `ExportService` - CSV export generation

### Jobs
- `AggregateDailyMetrics` - Background aggregation
- `GenerateReport` - Report generation
- `RecalculateAggregates` - Bulk recalculation

## Security

### Authentication
- Laravel's built-in authentication
- Session-based login
- CSRF protection

### Authorization
- Gates defined in `AuthServiceProvider`
- Policy-based access control
- Middleware protection on routes

### Data Protection
- Customer email masking for managers
- Date range restrictions for managers
- Export limitations based on role

## Performance

### Optimizations
- Database indexes on frequently queried columns
- Pre-aggregated daily metrics table
- Cached queries for dashboard
- Background job processing

### Query Performance
- All analytics queries use indexed columns
- Aggregation jobs run asynchronously
- Large exports processed in background

## Installation

```bash
# Run migrations
php artisan migrate:fresh

# Seed with 50k orders
php artisan db:seed

# Start queue worker (for background jobs)
php artisan queue:work
```

## Customization

### Adding New Metrics
1. Add method to appropriate Repository
2. Add endpoint to DashboardController
3. Update dashboard view with new chart

### Modifying Access Control
1. Update `AnalyticsPolicy`
2. Add/modify Gates in `AuthServiceProvider`
3. Update controller authorization checks

## License
MIT License
