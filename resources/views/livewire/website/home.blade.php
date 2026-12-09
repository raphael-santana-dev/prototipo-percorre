<div class="w-full">
    <div class="w-full h-8 px-4 flex items-center justify-center bg-[#FFA301]">
        <img src="{{ asset('images/ios-agora-e-percorre-1.png') }}"
             alt="IOS agora é Instituto Percorre"
             height="32"
             decoding="async"
             fetchpriority="high"
             class="h-8 w-auto mx-auto block">
    </div>

    <section id="hero"
             class="relative flex items-center justify-center min-h-[670px] px-5 py-24 bg-[#310B47] bg-center bg-no-repeat bg-cover transition-colors duration-300 dark:bg-gray-900"
             style="background-image: url('{{ asset('images/images/bg-hero.svg') }}');">
        <div class="relative z-10 px-4 mx-auto text-center max-w-5xl sm:px-6 lg:px-8">

            <h1 class="text-[36px] sm:text-[44px] lg:text-[48px] font-bold tracking-tight text-white leading-[1.15] font-sans">
                Seu caminho para o mercado<br class="hidden sm:inline"> começa aqui.
            </h1>

            <p class="max-w-2xl mx-auto mt-5 text-base sm:text-lg font-normal text-white/90">
                Cursos 100% gratuitos de formação profissional para jovens de 15 a 29 anos.
            </p>

            @if($inscricoesAbertas)
                <div class="mt-8 py-3.5 px-6 bg-white/10 backdrop-blur-md rounded-full inline-flex flex-col sm:flex-row items-center gap-3 border border-white/20">
                    <span class="text-white font-medium text-sm">As inscrições estão abertas!</span>
                    <a href="{{ route('publico.inscricao') }}"
                       class="px-5 py-2 text-xs font-bold uppercase tracking-wider text-[#310B47] bg-[#FFA301] hover:bg-[#e08e00] rounded-full transition-colors">
                        Inscreva-se
                    </a>
                </div>
            @endif
        </div>
    </section>
</div>