# Changelog — MK Rolrechten

## v1.0.0 — 2026-12-17

- Eerste versie: menu-items per rol verbergen en blokkeren, rechten per rol, rollen toevoegen/hernoemen/verwijderen.
- Import van de menu-instellingen van Admin Menu Editor (Pro).
- Administrators met een **@mediakanjers.nl**-adres zien altijd alles.
- Updates via GitHub-releases.

## Een nieuwe versie uitbrengen

1. Verhoog `Version:` en `MKRR_VERSION` in `mk-rolrechten.php`.
2. Werk dit bestand en `mk-rolrechten-update.json` bij (`version`, `download_url`, `changelog`).
3. Draai `python build.py`. Dat controleert of de versie overal gelijk is en maakt `dist/mk-rolrechten.zip`.
4. Maak op GitHub een release `vX.Y.Z` met `dist/mk-rolrechten.zip` als bijlage.
5. Push `mk-rolrechten-update.json` naar `main`. Sites zien de update binnen 6 uur, of direct via Dashboard → Updates → Opnieuw controleren.
