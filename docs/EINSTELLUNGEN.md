# WP Auto Correction – Einstellungen

Gespeichert in der Option `wpac_settings` (siehe `includes/Settings.php`).  
Gelernte Semantik-Muster: Option `wpac_semantic_patterns`.

## Standardwerte

| Schlüssel | Default | Bedeutung |
|-----------|---------|-----------|
| `language` | `de-DE` | Prüfsprache |
| `post_types` | `post`, `page` | Freigegebene Inhaltstypen |
| `correct_title` | `true` | Titel mitkorrigieren |
| `auto_apply_mode` | `safe` | Tippfehler-Automatik: `safe` / `aggressive` / `review_all` |
| `enable_on_save` | `false` | (vorbereitet) Auto beim Speichern |
| `provider` | `languagetool_free` | `languagetool_free` / `languagetool_pro` |
| `pro_api_key` | `''` | LanguageTool-Pro-Key |
| `ignored_rule_ids` | `[]` | Deaktivierte LT-Regeln |
| `custom_dictionary` | `[]` | Wörter, die nicht als Fehler gelten |
| `semantic_enabled` | `true` | Stufe 2 nach Rechtschreibung |
| `semantic_provider` | `heuristic` | `heuristic` / `ollama` / `openai` / `groq` |
| `semantic_auto_mode` | `trivial` | `off` / `trivial` / `aggressive` / `review_all` |
| `semantic_api_key` | `''` | KI-API-Key (Pro) |
| `semantic_model` | `''` | optionales Modell |
| `ollama_endpoint` | `http://127.0.0.1:11434` | lokaler Ollama-Endpoint |
| `ollama_model` | `llama3.2` | Ollama-Modell |
| `live_assist_enabled` | `false` | Stufe 3 (noch nicht aktiv) |

## Empfohlene Startkonfiguration

1. Sprache: **Deutsch (de-DE)**
2. Tippfehler-Automatik: **Sicher**
3. Semantik: **aktiv**, Provider **Heuristik**
4. Semantik-Automatik: **Nur Triviales automatisch**
5. Für stärkere Semantik später: **Ollama** lokal oder Pro-API

## Admin-UI

- **Einstellungen → Auto Correction**
- Editor: Seitenleiste „Auto Correction“ / Classic-Metabox
- Checkbox: „Auch Verständlichkeit prüfen“
- Bei semantischen Rückfragen: „Ähnliche Probleme genauso beheben“

## Post-Meta

| Meta-Key | Inhalt |
|----------|--------|
| `_wpac_pending_reviews` | Offene Rückfragen am Beitrag |
