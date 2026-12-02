<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Instagram,
    Sparkles,
    Users,
    Youtube,
} from 'lucide-vue-next';
</script>

<template>
    <footer class="landing-footer">
        <div class="landing-container">
            <div class="landing-footer-main">
                <Link
                    href="/"
                    class="landing-logo landing-logo-footer"
                >
                    <img
                        src="/images/sonrie-corriendo.png"
                        alt="Sonríe Corriendo"
                        class="landing-logo-image landing-logo-image-footer"
                    />
                </Link>

                <nav class="landing-footer-nav">
                    <a href="/">Inicio</a>
                    <a href="#eventos">Eventos</a>
                    <a href="#rutas">Rutas</a>
                    <a href="#galeria">Galería</a>
                    <a href="#tienda">Tienda</a>
                    <a href="#patrocinadores">Patrocinadores</a>
                    <a href="#clubes">Clubes</a>
                </nav>

                <div class="landing-socials">
                    
                    <a
                        href="https://www.instagram.com/sonriecorriendo?stkn=MWFuNDdyZTd1bzVm"
                        aria-label="Instagram"
                        class="landing-social"
                    >
                        <Instagram :size="24" />
                    </a>

                </div>
            </div>

            <!-- Sin animación: queda en el borde inferior, donde el reveal no se dispara -->
            <div class="landing-footer-bottom" data-no-reveal>
                <p>
                    © 2026 Sonríe Corriendo. Todos los derechos
                    reservados.
                </p>

                <div class="landing-footer-links">
                    <a href="#">Aviso de privacidad</a>
                    <a href="#">Términos y condiciones</a>
                </div>
            </div>
        </div>
    </footer>
</template>