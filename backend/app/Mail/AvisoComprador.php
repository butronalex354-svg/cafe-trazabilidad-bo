<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo corto para el comprador (o el administrador): un titulo, el texto
 * y un boton para abrir la pantalla en el sistema. En espanol o en ingles.
 */
class AvisoComprador extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $asunto,
        public string $titulo,
        public string $texto,
        public string $boton,
        public string $url,
        public string $idioma = 'es',
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->asunto);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.aviso-comprador',
            with: [
                'titulo' => $this->titulo,
                'texto' => $this->texto,
                'boton' => $this->boton,
                'url' => $this->url,
                'despedida' => $this->idioma === 'en' ? 'Thank you,' : 'Gracias,',
            ],
        );
    }
}
