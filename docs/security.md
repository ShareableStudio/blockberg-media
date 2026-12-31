# Security

The defaults are the strict ones.

| Risk | What the library does |
|---|---|
| Forgotten sign-in | Refuses everything until `access` is given |
| Uploading code | Allows a list of types, compares the content with the extension (new Office files: only that they are ZIP files), and refuses names such as `a.php.jpg` and `a.var.txt`. Old Office files and archives are off; types of your own can't be ones that run |
| Running an uploaded file | Writes an `.htaccess` for Apache. **nginx needs the rule below** |
| Leaving the folder | Refuses `..`, hidden files and symbolic links |
| SVG with script | Refuses SVG. With `allowSvg: true` it is cleaned |
| Very large pictures | Refuses more than `maxPixels` before opening the picture. AVIF is never opened: no thumbnail, no editing |
| Upload from an address | Off. With `allowUrl: true` only public servers, on ports 80 and 443, and not this server itself |
| Forged requests | Needs a token for every change |
| Location in photos | Removes EXIF, XMP and IPTC from uploaded JPEG files; the colour profile and the orientation stay |

## nginx

nginx does not read `.htaccess`. Put this **before** the block that runs PHP, with the address of
your own media folder: `/blockberg-media/uploads/` for the zip, `/storage/media/` in Laravel.

```nginx
location ^~ /uploads/ {
    autoindex off;
    location ~ /\. { deny all; }
    location ~* \.(php\d*|phtml|phps|pht|phar)(\.|$) { deny all; }
    location ~* \.svg$ {
        add_header X-Content-Type-Options nosniff always;
        add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox" always;
    }
    add_header X-Content-Type-Options nosniff always;
}
```

Without the rule, everyone can also read the alt texts and captions in `/uploads/.blockberg/`.

On Apache, `AllowOverride` must be on for the folder (`All`, as in XAMPP); otherwise it ignores the `.htaccess` too.
The headers for SVG files need `mod_headers`. Caddy and IIS don't read `.htaccess` either: write the same rules there.

## Know this

- Whoever knows the address of a file can open it: the web server sends it, without asking `access`
- `access` returns `true` to allow; anything else refuses. For an action on a folder it is asked about the folder, not
  about everything in it: who may copy, move or rename `open` can then read `open/private` under its new name. Refuse
  these on the folders above a closed one too, or use two libraries
- Copying, moving and renaming also ask for `View` of the item: who can't see a file can't copy it to a place where he
  can
- A `.htaccess` you put in a folder is not copied with it, and a copied file leaves it behind. Close a folder with
  `access` too, not only in the web server
- Thumbnails, alt texts and captions are in `.blockberg` inside the media folder. To keep them away from the web
  server, set `dataFolder` to a folder outside it
- With `moreTypes` you can allow archives and old Office files. What is inside is not checked: an archive can hold a program,
  a document a macro
- With Imagick, a moving WebP with many pictures in it gets no thumbnail: reading them all would fill the memory of the
  server
- Location data is removed from JPEG only, not from PNG, WebP, AVIF or video
- `allowUrl` can't know the public address of a server behind a router (NAT) or a load balancer. Pages that are open
  only to that address should ask for a password
- Files put in the folder in another way, such as FTP, are not checked
