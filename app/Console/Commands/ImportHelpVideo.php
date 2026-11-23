<?php

namespace App\Console\Commands;

use App\Enums\HelpVideoAudience;
use App\Models\HelpVideo;
use finfo;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Publier une vidéo de formation depuis un fichier déjà sur le serveur.
 *
 * Le chemin court de l'onglet « Aide » : la vidéo copiée par scp/SFTP est
 * importée telle quelle, sans passer par l'envoi par morceaux du navigateur.
 * Mêmes garanties que l'écran admin : disque privé, contenu vérifié par
 * finfo, rangée en fin de liste.
 *
 * Rejouable : un fichier de même nom et de même taille déjà publié n'est pas
 * importé deux fois.
 */
class ImportHelpVideo extends Command
{
    protected $signature = 'help-videos:import
                            {path : Chemin du fichier MP4 ou WebM à publier}
                            {--title= : Titre affiché (par défaut, le nom du fichier)}
                            {--description= : Description facultative}
                            {--audience=everyone : everyone, pharmacies ou network}';

    protected $description = "Publier une vidéo de formation de l'onglet Aide depuis un fichier local";

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Fichier introuvable ou illisible : {$path}");

            return self::FAILURE;
        }

        $audience = HelpVideoAudience::tryFrom((string) $this->option('audience'));

        if ($audience === null) {
            $this->error('Public inconnu : everyone, pharmacies ou network.');

            return self::FAILURE;
        }

        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = match ($mimeType) {
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            default => null,
        };

        if ($extension === null) {
            $this->error("Ce fichier n'est pas une vidéo MP4 ou WebM ({$mimeType}).");

            return self::FAILURE;
        }

        $name = basename($path);
        $size = (int) filesize($path);

        if ($size > HelpVideo::MAX_SIZE_BYTES) {
            $this->error('La vidéo dépasse la taille maximale de '.intdiv(HelpVideo::MAX_SIZE_BYTES, 1024 ** 3).' Go.');

            return self::FAILURE;
        }

        $existing = HelpVideo::query()
            ->whereNotNull('published_at')
            ->where('original_name', $name)
            ->where('size_bytes', $size)
            ->first();

        if ($existing !== null) {
            $this->line("Déjà publiée : « {$existing->title} » (n° {$existing->id}).");

            return self::SUCCESS;
        }

        $title = (string) ($this->option('title') ?: pathinfo($name, PATHINFO_FILENAME));
        $target = 'help-videos/'.Str::uuid().'.'.$extension;

        $this->line(sprintf('Copie de %s (%s Mo)…', $name, number_format($size / 1024 ** 2, 1, ',', ' ')));

        // Copié en flux par putFileAs : 200 Mo ne passent pas par la mémoire.
        Storage::disk(HelpVideo::DISK)->putFileAs(dirname($target), new File($path), basename($target));

        $video = DB::transaction(function () use ($title, $audience, $target, $name, $size, $mimeType): HelpVideo {
            $video = HelpVideo::query()->create([
                'title' => Str::limit($title, 150, ''),
                'description' => $this->option('description') ?: null,
                'audience' => $audience,
                'position' => (int) HelpVideo::query()->max('position') + 1,
                'path' => $target,
                'original_name' => $name,
                'size_bytes' => $size,
            ]);

            $video->forceFill(['received_bytes' => $size])->save();
            $video->publish($mimeType);

            return $video;
        });

        $this->info("Publiée : « {$video->title} » (n° {$video->id}), pour {$audience->label()}.");

        return self::SUCCESS;
    }
}
