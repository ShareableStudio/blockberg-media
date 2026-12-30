# HTTP API

One address, with the action in `r`: `media.php?r=items&folder=images`. It needs no rewrite rule.

- A `GET` takes its values from the address. A `POST` takes them as a form or as JSON (`Content-Type:
  application/json`); what is missing there may be in the address, such as `r=upload&folder=images`
- Every `POST` needs the token from `config`, in the header `X-CSRF-Token` or the field `_token`, not in
  the address
- A path is relative to the media folder: `images/cat.jpg`. The media folder itself is empty: `folder=`

| `r` | Method | Values | Permission |
|---|---|---|---|
| `app` | GET | `folder`, `locale` (`en`, `vi`) | View; the page of the screens |
| `picker.js`, `asset` | GET | `name` | none; the scripts and styles |
| `config` | GET | | View |
| `items` | GET | `folder`, `search`, `type`, `sort` (`name`, `modified`, `size`), `descending`, `page`, `perPage` (up to 200) | View |
| `folders` | GET | `folder` | View |
| `thumbnail` | GET | `path`, `size` (160, 320, 640) | View |
| `download` | GET | `path` | View |
| `upload` | POST | `folder`, `file` | Upload |
| `upload-url` | POST | `folder`, `url` | Upload |
| `folder/create` | POST | `folder`, `name` | CreateFolder |
| `rename` | POST | `path`, `name` | Rename |
| `move` | POST | `paths`, `target` | Move |
| `copy` | POST | `paths`, `target` | Copy |
| `delete` | POST | `paths` | Delete |
| `details` | POST | `path`, `alt`, `caption` | EditDetails |
| `image/edit` | POST | `path`, `rotate`, `flipHorizontal`, `flipVertical`, `crop`, `maxWidth`, `maxHeight`, `asCopy` | EditImage |

- `type` is `image`, `video`, `audio`, `document` or a MIME type, separated by commas
- `search` looks in the folders below too
- `move`, `copy` and `delete` take a list, up to 500. `move` and `copy` ask permission for the source and the target
- An upload or a copy never replaces a file: it gets a free name, such as `cat-2.jpg`. `move` and `rename` refuse
- With `slugNames: true` in `Config`, a new name is written for clean addresses: `Ảnh Đẹp.JPG` becomes
  `anh-dep.jpg`. This is for uploads, new folders and `rename`; existing files keep their names. Read the name from
  the answer
- `image/edit` turns, mirrors, crops and makes smaller, in this order. `crop` is `{x, y, width, height}`, measured
  after turning and mirroring

## A file

```json
{ "id": "images/cat.jpg", "url": "/uploads/images/cat.jpg", "alt": "", "width": 1200, "height": 800,
  "mime": "image/jpeg", "name": "cat.jpg", "size": 48213, "caption": "", "type": "image", "modified": 1767139200 }
```

`width` and `height` are `null` when they are not known. The `id` is the path, so it changes, with the address, when
the file is renamed or moved.

## An error

```json
{ "error": "The picture has too many pixels.", "code": "too_large" }
```

| Status | `code` |
|---|---|
| 403 | `access_denied`, `csrf`, `disabled` |
| 404 | `not_found` |
| 405 | `method` |
| 409 | `conflict` |
| 413 | `too_large` |
| 415 | `file_type` |
| 422 | `invalid_input`, `invalid_path`, `image`, `url_refused` |
| 500 | `server`; the error log of the server says what happened |
