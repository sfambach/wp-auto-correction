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
- Trivialitäten (z. B. doppelte Wörter, extrem lange Sätze) → direkt ändern
- Stärkere Eingriffe → Rückfrage
- Option **„Ähnliche Probleme genauso beheben“**:
  - gilt sofort für gleiche `pattern_key` im aktuellen Beitrag
  - wird als gelerntes Muster gespeichert und künftig bevorzugt auto-angewendet
- Provider:
  - **Heuristik** – lokal, kostenlos, ohne KI
  - **Ollama** – lokal, kostenlos, stärkere Semantik
  - **Groq / OpenAI** – Pro (API-Key)

### Stufe 3 – Hilfe beim Tippen (geplant)

- Live-Schreibhilfe bereits während der Texteingabe
- Sanfte Hinweise statt erst nachträglicher Korrektur
- Wiederverwendung von Stufe-1/2-Logik und gelernten Mustern
- In den Settings als Stub vorbereitet (`live_assist_enabled`, aktuell deaktiviert)

## Pipeline

```
Titel + Inhalt
    → Stufe 1: LanguageTool (Rechtschreibung)
    → Auto-Apply sicherer Treffer
    → Stufe 2: Semantik (optional)
    → Auto-Apply Triviales / gelernte Muster
    → Rückfragen-Liste (Tippfehler + Verständlichkeit)
    → Nutzer entscheidet (+ optional „ähnlich beheben“)
```

## Technische Leitplanken

- PHP 8.1+, OOP, WordPress Coding Standards
- REST API unter `wpac/v1`
- Keine Secrets im Repo; API-Keys nur in WP-Optionen
- Kostenlose Pfade zuerst; API-Keys = Pro-Option

## Nächste Schritte (Stufe 3)

1. Debounced Prüfung im Block-Editor beim Tippen
2. Inline-Hinweise / Sidebar-Vorschläge ohne vollständigen Rewrite
3. Opt-in, klare Performance-Grenzen, Offline/Heuristik-Fallback
