---
title: "Installation"
description: "Get started with Custom Fields in just a few steps"
canonical_url: "https://relaticle.github.io/custom-fields/getting-started/installation"
---
# Installation

> Get started with Custom Fields in just a few steps

Get started with Custom Fields in just a few steps.

## Requirements

- **PHP**: 8.3 or higher
- **Laravel**: 12 or higher
- **Filament**: 5.x
- **Tailwind CSS**: 4.0 or higher

## Installation

### 1. Purchase a License

[View pricing plans](https://relaticle.github.io/custom-fields/#pricing) and choose the one that fits your project.

### 2. Add Private Repository

Add our private Composer repository to your `composer.json`:

```json
{
    "repositories": [
        {
            "type": "composer",
            "url": "https://satis.relaticle.com"
        }
    ]
}
```

### 3. Install Package

```bash
composer require relaticle/custom-fields:^3.0
```

When prompted for authentication:

- **Username**: Your email (used for purchase)
- **Password**: Your license key

Your license key will be saved in Composer's auth file for future updates.

### 4. Run Installer

```bash
php artisan custom-fields:install
```

## Include CSS Assets

You need a custom Filament theme to include the Custom Fields styles. If you haven't set up a custom theme for Filament, follow the [Filament Docs](https://filamentphp.com/docs/5.x/panels/themes#creating-a-custom-theme) first.

Once you have a custom Filament theme set up, add the plugin's views to your theme CSS file:

**`resources/css/filament/admin/theme.css`**

```css
@source '../../../../vendor/relaticle/custom-fields/resources';
```

## Optional Configuration

### Publish Configuration File

```bash
php artisan vendor:publish --tag="custom-fields-config"
```

### Publish Language Files

```bash
php artisan vendor:publish --tag="custom-fields-translations"
```

### Publish Views (for customization)

```bash
php artisan vendor:publish --tag="custom-fields-views"
```

## Picking Up New Migrations After an Upgrade

Package migrations are not run automatically by `php artisan migrate` after a version
bump — they're only copied into your app the first time you install, or when you
explicitly republish them. If a release adds or changes a migration, republish and run
it:

```bash
php artisan vendor:publish --tag="custom-fields-migrations"
php artisan migrate
```

See the [upgrade guide](https://relaticle.github.io/custom-fields/getting-started/upgrade-guide#picking-up-new-migrations) for a
concrete example of a release that requires this step.


## Sitemap

See the full [sitemap](https://relaticle.github.io/custom-fields/sitemap.md) for all pages.
