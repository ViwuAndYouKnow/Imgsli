# Imageslider

**A simple before/after image comparison tool for the browser. Inspired by the now retired imgsli(dot)com website.**

Drop in 2 images. Drag the slider. Zoom in. Pan around. Compare & share with links that automatically expire after 7 days. Preview: **[Live Demo](https://viwuandyouknow.github.io/Imgsli/)**

![Preview](docs/preview.png)

---

## ✨ Features

* 🖼️ **Before / after slider** — smooth `clip-path` comparison
* 📂 **Drag & drop or paste** — drop images anywhere, replace either side individually, or paste a screenshot with Ctrl+V
* 🔍 **Zoom & pan** — scroll or pinch to zoom up to 8× and drag to move around
* 🔗 **Shareable comparisons** — upload two images and get a unique link to share with others (128-bit link IDs)
* ⏳ **Automatic expiry** — shared images are removed after 7 days (can be adjusted to your preference)
* 🖼️ **Multiple formats** — PNG, JPG, GIF, WebP, AVIF and BMP
* 📦 **10 MB limit** — maximum size per image (can be adjusted to your preference)
* ⚡ **No mismatched frames** — smart image loading to prevent bugs and instability
* 🕵️ **Private by default** — hidden info like GPS location is removed from JPG, PNG and WebP, without touching the quality. AVIF keeps it for now
* 🚧 **Upload limits** — 30 links per visitor per hour and 1 GB in total (can be adjusted at the top of `upload.php`)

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

PHP allows only 2 MB per file by default. For bigger pictures:

```bash
php -d upload_max_filesize=10M -d post_max_size=21M -S localhost:8000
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
* **nginx and others** ignore `.htaccess`, so block the folder yourself:

```nginx
location ^~ /uploadedpics/ { deny all; }
```

---

## 🔗 How sharing works

When you click **Create link**, the two images are uploaded to `upload.php`.

The server returns a unique ID:

```json
{
  "ok": true,
  "id": "<32-hex>"
}
```

The page turns that into a link: `https://host/path/<32-hex>`

Short links like that need the `.htaccess` file. On servers that ignore it, the page notices and uses `index.html?id=<32-hex>` instead. Both kinds always open.

Each comparison gets a random 16-byte ID encoded as hexadecimal.

Shared images are stored as:

```text
<id>_before.<ext>
<id>_after.<ext>
```

The server determines the actual MIME type using PHP's `finfo` rather than trusting the uploaded filename or client-provided MIME type.

### API

**Create a comparison**

```text
POST /upload.php
```

Files:

```text
before
after
```

**Get comparison information**

```text
GET /upload.php?id=<id>
```

Returns the expiration time.

**Get an image**

```text
GET /upload.php?id=<id>&img=before
GET /upload.php?id=<id>&img=after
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
