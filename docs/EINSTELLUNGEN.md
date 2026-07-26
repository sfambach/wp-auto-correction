# WP Auto Correction – Einstellungen

Gespeichert in der Option `wpac_settings` (siehe `includes/Settings.php`).  
Gelernte Semantik-Muster: `wpac_semantic_patterns`.  
Stilprofil-Extras: `wpac_style_profile`.

## Standardwerte (Auszug)

| Schlüssel | Default | Bedeutung |
|-----------|---------|-----------|
| `language` | `de-DE` | Prüfsprache |
| `auto_apply_mode` | `safe` | Tippfehler-Automatik |
| `semantic_enabled` | `true` | Stufe 2 |
| `semantic_provider` | `heuristic` | Heuristik / Ollama / OpenAI / Groq |
| `live_assist_enabled` | `false` | Stufe 3 Live-Hinweise |
| `live_assist_delay` | `1800` | Debounce in ms |
| `read_aloud_enabled` | `true` | Stufe 4 Vorlesen-Buttons |
| `preferred_sentence_max_words` | `28` | im Stilprofil |

## Wo was liegt

| Feature | Ort |
|---------|-----|
| Einstellungen 1–4 | Einstellungen → Auto Correction |
| Stilprofil (5) | gleiche Seite, eigener Speichern-Button |
| Bulk (6) | Werkzeuge → Auto Correction Bulk |
| Editor | Seitenleiste „Auto Correction“ |

## Empfohlen zum Start

1. Semantik: Heuristik, nur Triviales automatisch  
2. Live-Hilfe: nach Bedarf aktivieren  
3. Vorlesen: anlassen  
4. Bulk erst mit Dry-Run testen  
