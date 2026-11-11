# Fonts

Served from here, never from a CDN — see `resources/css/fonts.css` for the
`@font-face` declarations and the unicode ranges that split them.

| File | Family | Source package |
|---|---|---|
| `ibm-plex-sans-arabic-{arabic,latin}-{400,500,600,700}.woff2` | IBM Plex Sans Arabic | `@fontsource/ibm-plex-sans-arabic` |
| `plus-jakarta-sans-latin-variable.woff2` | Plus Jakarta Sans (variable, 200–800) | `@fontsource-variable/plus-jakarta-sans` |

Both are SIL Open Font License 1.1; the licence text sits beside the files
(`*-OFL.txt`) and has to stay there.

The printed report does not use these. A PDF embeds its letters whole, and
no PDF engine reads WOFF2 — so the same family sits in `resources/fonts`
as TrueType for that one job. See the README there.

The packages are dev dependencies only so the files can be refreshed:

```bash
npm install
for w in 400 500 600 700; do
  for s in arabic latin; do
    cp "node_modules/@fontsource/ibm-plex-sans-arabic/files/ibm-plex-sans-arabic-$s-$w-normal.woff2" "public/fonts/ibm-plex-sans-arabic-$s-$w.woff2"
  done
done
cp node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2 public/fonts/plus-jakarta-sans-latin-variable.woff2
```
