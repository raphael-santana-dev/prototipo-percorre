<?php

namespace App\Modules\Comunicacao\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ComunicadoMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $assunto;
    public string $corpoHtml;
    public array $anexos;

    public function __construct(string $assunto, string $corpoHtml, array $anexos = [])
    {
        $this->assunto   = $assunto;
        $this->corpoHtml = $corpoHtml;
        $this->anexos    = $anexos;
    }

    public function envelope(): Envelope
    {
        $fromAddress = (string) config('mail.from.address', '');
        $fromName    = (string) config('mail.from.name', config('app.name', 'Instituto Percorre'));

        return new Envelope(
            from: $fromAddress !== '' ? new Address($fromAddress, $fromName) : null,
            subject: $this->assunto,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->corpoHtml);
    }

    public function attachments(): array
    {
        if (empty($this->anexos)) {
            return [];
        }

        $disk     = Storage::disk('public');
        $arquivos = [];

        foreach ($this->anexos as $caminho) {
            if (is_string($caminho) && $caminho !== '' && $disk->exists($caminho)) {
                $arquivos[] = Attachment::fromStorageDisk('public', $caminho);
            }
        }

        return $arquivos;
    }
}