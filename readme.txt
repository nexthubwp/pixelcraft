=== PixelCraft ===
Contributors: nextpress
Tags: image optimization, compress images, webp, lazy load, resize images
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compress, convert, resize and lazy-load your images on your own server.

== Description ==

PixelCraft makes the images in your media library smaller. All work happens on your own server: no account, no upload to an outside service, no image limit.

* **Compression.** Lossless (pixels stay identical) or lossy with adjustable quality, for JPEG, PNG, WebP and GIF.
* **Bulk optimization.** Works in the background. Pause, resume, cancel and retry. Continues after a server restart.
* **WebP.** Copies of JPEG and PNG images, with the original as fallback for older browsers.
* **Lazy loading.** For images and iframes, using the browser's own feature.
* **Resizing.** A maximum width and height for oversized images.
* **Media library.** Results and actions in list view, grid view and the PixelCraft dashboard.
* **Real numbers.** Every statistic comes from files that were processed on your site.

PixelCraft asks for permission before it replaces any image file.

= PixelCraft Pro =

Adds AVIF, compression profiles, backup and restore, CDN addresses, schedules, advanced lazy loading and resizing rules, and analytics. Pro is included with an eligible NextPress Hub membership.

== Installation ==

1. Plugins > Add New Plugin > Upload Plugin, choose pixelcraft.zip, install and activate.
2. Open PixelCraft in the menu and allow it to replace image files.
3. Start Bulk Optimize.

Make a backup of your site first if you may want the original files back.

== Frequently Asked Questions ==

= Can I get my original images back? =
The free version replaces files and keeps no copy. PixelCraft Pro stores the originals and restores them with one click. WordPress itself keeps the full-size original of very large uploads, and PixelCraft does not touch that file.

= What does my server need? =
PHP 8.1 and the GD or Imagick extension. Imagick gives better PNG and GIF results. PixelCraft > Tools shows what is available.

= Why did lossless mode save so little on my JPEG files? =
Lossless JPEG mode only removes hidden data such as camera details and embedded previews. Choose lossy mode for large savings.

= What happens when I delete the plugin? =
Your images stay as they are. Settings, history and WebP copies are deleted only if you switch on "Delete data on uninstall".

== Source code ==

The dashboard is built with React, TypeScript, Tailwind CSS and Vite. The complete source is in the src folder. Run "npm install" and "npm run build" to build it.

== Changelog ==

= 1.0.0 =
* First release.
