# WP Auto Correction – Konzept & Roadmap

## Problem

Autorinnen und Autoren mit Legasthenie sehen eigene Tipp- und Formulierungsfehler oft nicht. Beiträge und Seiten in WordPress sollen möglichst einfach und schnell korrigiert werden – automatisch, wo klar, mit Rückfragen nur im Zweifel.

## Produktstufen

### Stufe 1 – Rechtschreibung / Tippfehler (umgesetzt)

- Ein Klick: „Text korrigieren“ im Editor
- LanguageTool (kostenlos ohne API-Key; Pro-Key optional)
- HTML-Struktur bleibt erhalten
- Eindeutige Tippfehler → automatisch
- Mehrdeutige Fälle → Rückfragen-Liste
- Eigenes Wörterbuch für Namen/Fachbegriffe
- Gutenberg-Seitenleiste + Classic-Metabox

### Stufe 2 – Semantik / Verständlichkeit (umgesetzt)

- Nach der Rechtschreibung: Prüfung, ob Sätze verständlich sind
- Trivialitäten → direkt ändern; stärkere Eingriffe → Rückfrage
- **„Ähnliche Probleme genauso beheben“** speichert Muster
- Provider: Heuristik, Ollama (lokal), Groq/OpenAI (Pro)

### Stufe 3 – Hilfe beim Tippen (umgesetzt)

- Opt-in Live-Schreibhilfe während der Eingabe
- Debounced, leichte Prüfung (Heuristik, kein Voll-Rewrite)
- Hinweise in der Seitenleiste – du entscheidest, ob du übernimmst

### Stufe 4 – Vorlesen & Prüfen (umgesetzt)

- Text oder Rückfragen vorlesen lassen (Browser Speech Synthesis)
- Fehler oft hörbar, auch wenn optisch übersehen
- Start/Stop in der Editor-Seitenleiste

### Stufe 5 – Stilprofil (umgesetzt)

- Profil aus Wörterbuch, gelernten Mustern, ignorierten Pattern-Keys
- Sichtbar unter Einstellungen; fließt in Semantik-Prompts ein
- Je mehr Entscheidungen, desto weniger wiederholte Rückfragen

### Stufe 6 – Alte Beiträge aufräumen (umgesetzt)

- Bulk-Seite: Beiträge/Seiten auswählen und nacheinander prüfen
- Speichert Korrekturen + offene Rückfragen am jeweiligen Beitrag
- Sanfte Rate-Limits gegenüber Free-APIs

## Pipeline

```
Schreiben (Stufe 3 Hinweise)
    → Klick „Text korrigieren“
    → Stufe 1 Rechtschreibung
    → Stufe 2 Semantik (+ Stilprofil)
    → Rückfragen (+ optional vorlesen, Stufe 4)
    → Muster → Stilprofil (Stufe 5)
Bulk (Stufe 6): gleiches für viele Beiträge
```

## Technische Leitplanken

- PHP 8.1+, OOP, WordPress Coding Standards
- REST API unter `wpac/v1`
- Keine Secrets im Repo; API-Keys nur in WP-Optionen
- Kostenlose Pfade zuerst; API-Keys = Pro-Option
