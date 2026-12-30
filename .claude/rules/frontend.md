---
paths:
  - "packages/frontend/**"
---

# Frontend

- `core/`: plain TypeScript (API client, state, types), no Vue. `app/`: the screens, Vue 3 with
  `<script setup lang="ts">`. `picker/`: `picker.js`, no Vue, one global: `BlockbergMedia`
- TypeScript is strict; no `any`
- Requests go through the API client only, which adds the CSRF token
- Texts come from `lang/`, in English and Vietnamese; none in a component
- Never `v-html` with a file name, a caption or any other data
- The picker accepts messages from its own origin and its own iframe only
- Works with the keyboard, and on a phone
- Users never need Node: the build goes to `packages/core/dist`, which is in every release
