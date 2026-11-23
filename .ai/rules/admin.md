---
paths:
  - 'app/Http/Controllers/Admin/HelpVideo*'
---

# Admin

## Vidéos d'aide : disque privé, envoi par morceaux, finfo sur le fichier
Décision du 23/11/2026. Les vidéos de l'onglet « Aide » (`help_videos`) vivent sur le disque privé `local` (`help-videos/`), jamais sous public/ ni dans git, et ne sortent que par `HelpVideoStreamController` (BinaryFileResponse, gère `Range`) après `HelpVideo::visibleTo()` : l'admin voit tout, une officine `everyone` + `pharmacies`, 404 sinon. L'hébergement est mutualisé : l'envoi se fait en morceaux de `HelpVideo::CHUNK_BYTES` (4 Mo, sous le post_max_size de 8 Mo par défaut) dans le corps brut de PUT avec l'en-tête `Upload-Offset` ; le serveur rend toujours `received`, d'où le navigateur repart (`resources/js/lib/chunkedUpload.ts`). Ne pas remonter la taille du morceau sans vérifier le post_max_size de la prod. Le type est vérifié à la fin par `finfo` sur le fichier, pas par `Storage::mimeType()`, qui retombe sur l'extension (un texte nommé .mp4 passait). Envoi non publié depuis 24 h : purgé par `model:prune` avec son fichier (hook `deleted`).
