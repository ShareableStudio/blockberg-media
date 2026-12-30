# Security

The defaults are the strict ones.

| Risk | What the library does |
|---|---|
| Forgotten sign-in | Refuses everything until `access` is given |
| Uploading code | Allows a list of types, compares the content with the extension, and refuses names such as `a.php.jpg` |
| Running an uploaded file | Writes an `.htaccess` for Apache. **nginx needs the rule below** |
| Leaving the folder | Refuses `..`, hidden files and symbolic links |
| SVG with script | Refuses SVG. With `allowSvg: true` it is cleaned |
| Very large pictures | Refuses more than `maxPixels` before opening the picture |
| Upload from an address | Off. With `allowUrl: true` only public servers, on ports 80 and 443 |
| Forged requests | Needs a token for every change |
| Location in photos | Removes EXIF, XMP and IPTC from uploaded JPEG files; the colour profile and the orientation stay |

## nginx

nginx does not read `.htaccess`. Put this **before** the block that runs PHP:

```nginx
location ^~ /uploads/ {
    location ~ /\. { deny all; }
    location ~* \.(php\d*|phtml|phps|pht|phar)(\.|$) { deny all; }
    location ~* \.svg$ {
        add_header X-Content-Type-Options nosniff always;
        add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox" always;
    }
    add_header X-Content-Type-Options nosniff always;
}
```

On Apache, `AllowOverride` must be on for the folder (`All`, as in XAMPP); otherwise it ignores the `.htaccess` too.

## Know this

- Whoever knows the address of a file can open it: the web server sends it, without asking `access`
- `access` returns `true` to allow; anything else refuses. For an action on a folder it is asked about the folder, not
  about everything in it
- Thumbnails, alt texts and captions are in `.blockberg` inside the media folder. To keep them away from the web
  server, set `dataFolder` to a folder outside it
- Location data is removed from JPEG only, not from PNG, WebP, AVIF or video
- Files put in the folder in another way, such as FTP, are not checked
