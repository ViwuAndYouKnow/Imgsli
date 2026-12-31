<img src="docs/icon.svg" width="128" alt="">

# Imageslider

**A simple before/after image comparison tool for the browser. Inspired by the now retired imgsli(dot)com website.**

Drop in 2 to 8 images. Drag the slider. Zoom in. Pan around. Compare & share with links that automatically expire after 7 days. Preview: **[Live Demo](https://viwuandyouknow.github.io/Imgsli/)**

![Preview](docs/screenshot.png)

---

## ✨ Features

* 🖼️ **Before / after slider** — smooth `clip-path` comparison
* 🗂️ **Up to 8 images in one link** — choose which one is on the left and which one is on the right
* 📂 **Drag & drop or paste** — drop images anywhere, or paste a screenshot with Ctrl+V
* ✏️ **Name your images** — click a name before you make the link, so people know what they're looking at
* 🔥 **Differences** — shows what changed between two images, down to a single pixel
* 👆 **Hold to flip** — switch between the two images in the same spot
* 🔍 **Zoom & pan** — scroll or pinch to zoom in until you see single pixels, drag to move around
* 🔗 **Shareable links** — also to two specific images: `#4-1` at the end opens image 4 on the left and 1 on the right
* ⏳ **Automatic expiry** — shared images are removed after 7 days, or right away with **Delete now**
* 🖼️ **Multiple formats** — PNG, JPG, GIF, WebP, AVIF and BMP, up to 10 MB each
* 🕵️ **Private by default** — links can't be guessed, and hidden info like GPS location is removed from JPG, PNG and WebP without touching the quality. AVIF keeps it for now
* 🚧 **Upload limits** — 30 links per visitor per hour and 1 GB in total

The limits and the 7 days can be changed at the top of `upload.php`.

### Keyboard

| Key | What it does |
|---|---|
| ← → | move the slider |
| ↑ ↓ | next image on the right (with Shift: on the left) |
| 1 – 8 | pick an image for the right (with Shift: for the left) |
| Space | hold to flip |
| D | differences |
| Esc | close or go back |

---

> [!IMPORTANT]
> **Using a version from before December 31, 2026? Please update.** In the old one, anyone could get a list of all shared links. Replace `index.html` and `upload.php`, add both `.htaccess` files, and delete `comparisons.json` and `debug.log` from your server. Links people already have keep working.

---

## 🚀 Run it locally

Imageslider requires **PHP 7.x or newer**, the `fileinfo` extension, and write access to the project directory.

```text
index.html          the page
upload.php          stores the images and hands out links
.htaccess           short links, and keeps logs private
sample/             the demo images
uploadedpics/       where shared images end up
docs/               only for this README
```

There is no database. The pictures in `uploadedpics/` are the list, and their age decides when they are deleted.

### Using PHP's built-in server

```bash
git clone https://github.com/ViwuAndYouKnow/Imgsli.git
cd Imgsli
php -S localhost:8000
```

Then open:

```text
http://localhost:8000
```

PHP allows only 2 MB per file and 8 MB in total by default. For 8 images of 10 MB:

```bash
php -d upload_max_filesize=10M -d post_max_size=81M -S localhost:8000
```

If something doesn't work, set `DEBUG` to `true` at the top of `upload.php` and open:

```text
http://localhost:8000/upload.php?diag=1
```

Set it back to `false` afterwards.

### Putting it online

* **Upload** `index.html`, `upload.php`, `.htaccess`, `sample/` and `uploadedpics/`. The rest is only for GitHub.
* **Keep PHP up to date.** Security holes in PHP itself can't be fixed by this project.
* **Apache:** there are two `.htaccess` files, one of them inside `uploadedpics/`. That folder should answer with a 403 when you open it.
* **nginx and others** ignore `.htaccess`, so block the folder and the logs yourself (add the path if it isn't in the main folder):

```nginx
location ^~ /uploadedpics/ { deny all; }
location ~ \.(json|log)$ { deny all; }
```

---

## 🔗 How sharing works

When you click **Create link**, the images are uploaded to `upload.php`.

The server returns a unique ID, and a key that can delete the link again:

```json
{
  "ok": true,
  "id": "<32-hex>",
  "key": "<32-hex>"
}
```

The page turns that into a link: `https://host/path/<32-hex>`

Short links like that need the `.htaccess` file. On servers that ignore it, the page notices and uses `index.html?id=<32-hex>` instead. Both kinds always open.

Add `#4-1` to open a link with image 4 on the left and image 1 on the right. The page does this by itself when you pick other images.

Each comparison gets a random 16-byte ID encoded as hexadecimal.

Shared images are stored as:

```text
<id>_1.<ext>  to  <id>_8.<ext>
<id>_info.json     the names, and a hash of the key
```

Older links with `_before` and `_after` still open until they expire.

The server determines the actual MIME type using PHP's `finfo` rather than trusting the uploaded filename or client-provided MIME type.

### Is it really deleted?

`links.log` shows when a link was made and when its images were deleted, and says `FAILED` if a file is still there. It has no IP addresses, no names and only the first 8 characters of a link. Expired images are cleaned up when someone opens or makes a link. Your time zone and `KEEP_LOG` are at the top of `upload.php`.

### API

**Create a comparison**

```text
POST /upload.php
```

```text
pictures[]    2 to 8 files
names[]       a name for each one, up to 40 characters (optional)
```

**Delete a comparison**

```text
POST /upload.php
```

```text
delete        the id
key           the key you got when you made it
```

**Get comparison information**

```text
GET /upload.php?id=<id>
```

Returns the names and the expiration time.

**Get an image**

```text
GET /upload.php?id=<id>&img=1
```

Comparisons automatically expire after **7 days**.

---

## 🖼️ Demo images

The default sample comparison uses images sourced from **Unsplash**. They are included only as demonstration content so the application has something to display on first launch.

They are not part of the application's core functionality, and you can replace them with your own images in:

```text
sample/before.png
sample/after.png
```

If distributing the project, make sure the particular images you use are permitted under their applicable Unsplash/license terms and attribution requirements.

---

## 📄 License

**PolyForm Noncommercial 1.0.0**

Free for personal, hobby, research, education, and other non-commercial use. Credit is required.

Commercial / for-profit use requires a separate license.

See [`LICENSE`](LICENSE) for the complete license terms.
