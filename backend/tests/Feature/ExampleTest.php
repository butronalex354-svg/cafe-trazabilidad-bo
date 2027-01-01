<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_la_direccion_de_la_api_lleva_al_sistema(): void
    {
        $this->get('/')->assertRedirect(rtrim(config('services.google.frontend_url'), '/'));
        $this->get('/up')->assertOk();
    }
}
