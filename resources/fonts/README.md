# Fonts for the PDF report

The same typeface the interface is set in, in the format a PDF needs.

| File | Family | Weight |
|---|---|---|
| `IBMPlexSansArabic-Regular.ttf` | IBM Plex Sans Arabic | 400 |
| `IBMPlexSansArabic-SemiBold.ttf` | IBM Plex Sans Arabic | 600 |
| `IBMPlexSansArabic-Bold.ttf` | IBM Plex Sans Arabic | 700 |

These are **not** the files the browser gets. Those are in `public/fonts`,
as WOFF2 split by unicode range, and a PDF engine cannot read either the
compression or the split — a PDF carries its letters inside it, whole, so
that a reader who has never installed the font still sees them. Hence
TrueType, here, out of the public directory.

One family covers both languages: IBM Plex Sans Arabic has a full Latin
set of its own, so an English report and an Arabic one are set in the same
face and the engine is never asked to substitute. (It will, if allowed —
see `App\Reports\PdfDocument` and **D-052**.)

SIL Open Font License 1.1; the licence text is beside the files
(`IBMPlexSansArabic-OFL.txt`) and has to stay there.

To refresh them, from the Google Fonts repository, which is where the
family is published as static TrueType:

```bash
for w in Regular SemiBold Bold; do
  curl -sL -o "resources/fonts/IBMPlexSansArabic-$w.ttf" \
    "https://raw.githubusercontent.com/google/fonts/main/ofl/ibmplexsansarabic/IBMPlexSansArabic-$w.ttf"
done
curl -sL -o resources/fonts/IBMPlexSansArabic-OFL.txt \
  https://raw.githubusercontent.com/google/fonts/main/ofl/ibmplexsansarabic/OFL.txt
```
