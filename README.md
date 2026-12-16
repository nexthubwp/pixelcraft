# PixelCraft

Compress, convert, resize, and lazy-load images on your WordPress site. PixelCraft processes images on your own server without sending them to an outside service.

**Version:** 1.0.0  
**Requirements:** WordPress 6.2+, PHP 8.1+, and GD or Imagick

## Features

- Lossless or quality-adjustable lossy compression for JPEG, PNG, WebP, and GIF
- Background bulk optimization with pause, resume, cancel, and retry controls
- WebP copies for JPEG and PNG images, with the original available as a fallback
- Lazy loading for images and iframes using native browser support
- Maximum width and height limits for oversized images
- Optimization results and actions in the WordPress media library and PixelCraft dashboard
- Processing statistics based on files optimized on your site
- Confirmation before replacing image files

PixelCraft Pro adds AVIF, compression profiles, backup and restore, CDN addresses, schedules, advanced lazy loading and resizing rules, and analytics. Pro is included with an eligible NextPress Hub membership.

## Installation

1. Upload `pixelcraft.zip` from **Plugins → Add New Plugin → Upload Plugin**, or copy the plugin directory into `wp-content/plugins/`.
2. Activate **PixelCraft** in WordPress.
3. Open **PixelCraft** in the admin menu and choose whether to allow image file replacement.
4. Start **Bulk Optimize** when you’re ready to process your media library.

Make a backup of your site first if you may want the original images back. The free version replaces files and does not keep copies. PixelCraft Pro can back up and restore originals.

## Development

Requirements: Node.js and npm.

```sh
npm ci
npm run dev
```

`npm run dev` rebuilds the dashboard bundle as source files change. The output is written to `dist/`.

## Build and type check

```sh
npm run typecheck
npm run build
```

The build runs the TypeScript check and compiles the dashboard assets into `dist/`. The checked-in files are loaded by the plugin, so they are included for installations that do not run a Node.js build step.

## Server capabilities

PixelCraft uses the GD or Imagick PHP extension for image processing. Imagick can provide better results for PNG and GIF files. Open **PixelCraft → Tools** in WordPress to see the capabilities available on your server.

## Project layout

```text
assets/       Static plugin assets
dist/        Compiled dashboard assets loaded by WordPress
 docs/        Plugin guide
 includes/    WordPress plugin PHP modules
 languages/   Translation template
 src/         React, TypeScript, and CSS source
```

## License

PixelCraft is licensed under **GPL-2.0-or-later**. See the license information in [`pixelcraft.php`](pixelcraft.php).
