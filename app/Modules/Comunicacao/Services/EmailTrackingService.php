<?php

namespace App\Modules\Comunicacao\Services;

use App\Modules\Comunicacao\Domain\Models\ComunicacaoLog;
use App\Modules\Comunicacao\Domain\Models\EmailTemplate;

class EmailTrackingService
{
    public static function base64UrlEncode(string $valor): string
    {
        return rtrim(strtr(base64_encode($valor), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        // Suporta Base64 URL-safe e Base64 padrão (inclusive quando '+' vira espaço em clientes de e-mail)
        $normalizado = strtr(str_replace(' ', '+', $valor), '-_', '+/');
        $resto = strlen($normalizado) % 4;
        if ($resto > 0) {
            $normalizado .= str_repeat('=', 4 - $resto);
        }

        $decodificado = base64_decode($normalizado, true);
        return $decodificado !== false ? $decodificado : null;
    }

    /**
     * Extrai todos os links clicáveis (<a href>, botões configurados e variáveis {{link_*}}) de um template.
     */
    public static function extrairLinksDoTemplate(?EmailTemplate $template): array
    {
        if (!$template) {
            return [];
        }

        $links = [];
        $chavesVistas = [];

        $adicionarLink = function (string $url, string $texto) use (&$links, &$chavesVistas) {
            $urlLimpa = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $textoLimpo = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));

            if (
                $urlLimpa === '' ||
                $urlLimpa === '#' ||
                str_starts_with(strtolower($urlLimpa), 'mailto:') ||
                str_starts_with(strtolower($urlLimpa), 'tel:')
            ) {
                return;
            }

            $dinamico = str_contains($urlLimpa, '{{');
            $chave = $urlLimpa;

            if (isset($chavesVistas[$chave])) {
                return;
            }
            $chavesVistas[$chave] = true;

            $rotulo = $textoLimpo !== ''
                ? "{$textoLimpo} ({$urlLimpa})"
                : $urlLimpa;

            $links[] = [
                'chave'    => $chave,
                'url'      => $urlLimpa,
                'texto'    => $textoLimpo,
                'dinamico' => $dinamico,
                'label'    => mb_strlen($rotulo) > 95 ? mb_substr($rotulo, 0, 92) . '...' : $rotulo,
            ];
        };

        $corpo = (string) ($template->corpo ?? '');

        // 1. Links <a href="...">Texto</a> no corpo HTML
        if ($corpo !== '' && preg_match_all('/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $corpo, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $adicionarLink($m[1], $m[2]);
            }
        }

        // 2. Botões com URL configurados no template
        $botoes = is_array($template->botoes)
            ? $template->botoes
            : (json_decode($template->botoes ?? '[]', true) ?: []);

        foreach ($botoes as $btn) {
            $urlBtn = (string) ($btn['url'] ?? '');
            $txtBtn = (string) ($btn['texto'] ?? $btn['text'] ?? 'Botão');
            if ($urlBtn !== '') {
                $adicionarLink($urlBtn, $txtBtn);
            }
        }

        // 3. Variáveis de link soltas no corpo (ex: {{link_retomada}}, {{link_login}}, {{url_formulario}})
        if ($corpo !== '' && preg_match_all('/\{\{\s*((?:link|url)_[a-zA-Z0-9_]+)\s*\}\}/i', $corpo, $varMatches)) {
            foreach (array_unique($varMatches[1] ?? []) as $varNome) {
                $adicionarLink('{{' . $varNome . '}}', 'Variável dinâmica ' . $varNome);
            }
        }

        return $links;
    }

    /**
     * Verifica se um evento de clique (url_destino / texto_link) corresponde ao link configurado na etapa.
     */
    public static function eventoCorrespondeAoLink(
        string $filtroAlvo,
        ?string $urlDestinoEvento,
        ?string $textoLinkEvento = null,
        ?string $filtroTexto = null
    ): bool {
        $alvo = trim($filtroAlvo);
        if ($alvo === '' || $alvo === 'qualquer') {
            return true;
        }

        $urlEvento = trim((string) $urlDestinoEvento);
        $txtEvento = mb_strtolower(trim((string) $textoLinkEvento), 'UTF-8');
        $txtAlvo   = mb_strtolower(trim((string) $filtroTexto), 'UTF-8');

        // 1. Link dinâmico com variável (ex: {{link_retomada}} ou https://site.com/rota/{{1}})
        if (str_contains($alvo, '{{')) {
            if ($txtAlvo !== '' && $txtEvento !== '' && str_contains($txtEvento, $txtAlvo)) {
                return true;
            }

            // Prefixo estático antes da variável (ex: https://site.com/f/{{slug}})
            $prefixo = trim(explode('{{', $alvo, 2)[0]);
            if ($prefixo !== '' && mb_strlen($prefixo) >= 8 && $urlEvento !== '') {
                if (str_starts_with(mb_strtolower($urlEvento, 'UTF-8'), mb_strtolower($prefixo, 'UTF-8'))) {
                    return true;
                }
            }

            // Mapeamento de variáveis dinâmicas conhecidas do sistema
            $alvoLower = strtolower($alvo);
            $urlLower  = strtolower($urlEvento);

            if (str_contains($alvoLower, 'link_retomada') || str_contains($alvoLower, 'url_formulario')) {
                return str_contains($urlLower, '/retomar') || str_contains($urlLower, 'retomar_token=') || str_contains($urlLower, '/f/');
            }
            if (str_contains($alvoLower, 'link_login')) {
                return str_contains($urlLower, '/login');
            }
            if (str_contains($alvoLower, 'link_assinatura')) {
                return str_contains($urlLower, 'assinatura');
            }

            return false;
        }

        // 2. Comparação de URL fixa (normaliza barra final e caixa)
        $normalizarUrl = static function (string $u): string {
            $u = trim($u);
            if (!preg_match('/^https?:\/\//i', $u)) {
                return mb_strtolower(rtrim($u, '/'), 'UTF-8');
            }
            $parts = parse_url($u);
            $host  = strtolower($parts['host'] ?? '');
            $path  = rtrim($parts['path'] ?? '', '/');
            $query = isset($parts['query']) ? ('?' . $parts['query']) : '';
            return $host . $path . $query;
        };

        $alvoNorm   = $normalizarUrl($alvo);
        $eventoNorm = $normalizarUrl($urlEvento);

        if ($alvoNorm !== '' && $eventoNorm !== '') {
            if ($alvoNorm === $eventoNorm) {
                return true;
            }
            // Se o alvo não tem query string, aceita a mesma URL com parâmetros UTM/tracking extras
            if (!str_contains($alvoNorm, '?') && str_starts_with($eventoNorm, $alvoNorm . '?')) {
                return true;
            }
            if (str_contains($eventoNorm, $alvoNorm)) {
                return true;
            }
        }

        // 3. Fallback por texto do botão/link (útil para filtro personalizado)
        if ($txtEvento !== '' && str_contains($txtEvento, mb_strtolower($alvo, 'UTF-8'))) {
            return true;
        }

        if ($txtAlvo !== '' && $txtEvento !== '' && $txtEvento === $txtAlvo) {
            return true;
        }

        return false;
    }

    /**
     * Envolve o corpo do template no Layout Padrão e injeta o rastreamento de abertura e cliques.
     */
    public static function empacotarEmail(string $corpoBruto, ComunicacaoLog $log, string $assunto = ''): string
    {
        $token = $log->tracking_token;
        $corpoProcessado = $corpoBruto;

        // 1. Reescreve todos os links <a href="..."> para passarem pelo rastreador de cliques
        if ($token) {
            $corpoProcessado = preg_replace_callback(
                '/<a\s+([^>]*?)href=["\']([^"\']+)["\']([^>]*?)>(.*?)<\/a>/is',
                function ($matches) use ($token) {
                    $antesHref = $matches[1];
                    $urlOriginal = html_entity_decode(trim($matches[2]), ENT_QUOTES, 'UTF-8');
                    $depoisHref = $matches[3];
                    $conteudoInterno = $matches[4];

                    // Ignora links vazios, âncoras puras, mailto, tel ou links já rastreados
                    if (
                        $urlOriginal === '' ||
                        $urlOriginal === '#' ||
                        str_starts_with(strtolower($urlOriginal), 'mailto:') ||
                        str_starts_with(strtolower($urlOriginal), 'tel:') ||
                        str_contains($urlOriginal, '/email/t/c/')
                    ) {
                        return $matches[0];
                    }

                    $textoBotao = trim(strip_tags($conteudoInterno)) ?: 'Link / Botão';

                    $urlRastreada = route('email.tracking.click', [
                        'token' => $token,
                        'url'   => self::base64UrlEncode($urlOriginal),
                        'label' => self::base64UrlEncode(mb_substr($textoBotao, 0, 120)),
                    ]);

                    return '<a ' . $antesHref . 'href="' . e($urlRastreada) . '"' . $depoisHref . '>' . $conteudoInterno . '</a>';
                },
                $corpoProcessado
            );
        }

        // 2. Gera a URL do pixel invisível de abertura
        $pixelUrl = $token ? route('email.tracking.open', ['token' => $token]) : null;

        // 3. Verifica se existe um logo público PNG/SVG para o topo do e-mail
        $headerImageUrl = file_exists(public_path('images/logo-email.png'))
            ? asset('images/logo-email.png')
            : null;

        return view('emails.layouts.padrao', [
            'assunto'        => $assunto ?: $log->assunto,
            'corpoHtml'      => $corpoProcessado,
            'pixelUrl'       => $pixelUrl,
            'headerImageUrl' => $headerImageUrl,
        ])->render();
    }

    /**
     * Extrai Dispositivo, Navegador/Cliente e Sistema Operacional gratuitamente via User-Agent
     */
    public static function analisarUserAgent(?string $userAgent): array
    {
        if (!$userAgent) {
            return [
                'dispositivo' => 'Desconhecido',
                'navegador' => 'Desconhecido',
                'sistema_operacional' => 'Desconhecido',
            ];
        }

        $ua = strtolower($userAgent);

        // Dispositivo
        if (str_contains($ua, 'googleimageproxy')) {
            $dispositivo = 'Proxy do Gmail';
        } elseif (str_contains($ua, 'ipad') || str_contains($ua, 'tablet')) {
            $dispositivo = 'Tablet';
        } elseif (str_contains($ua, 'iphone') || str_contains($ua, 'android') || str_contains($ua, 'mobile')) {
            $dispositivo = 'Smartphone (Mobile)';
        } else {
            $dispositivo = 'Computador (Desktop)';
        }

        // Sistema Operacional
        $so = match (true) {
            str_contains($ua, 'windows') => 'Windows',
            str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ios') => 'iOS (Apple)',
            str_contains($ua, 'macintosh') || str_contains($ua, 'mac os') => 'macOS',
            str_contains($ua, 'android') => 'Android',
            str_contains($ua, 'linux') => 'Linux',
            default => 'Outro / Proxy Webmail',
        };

        // Navegador / Cliente de E-mail
        $navegador = match (true) {
            str_contains($ua, 'googleimageproxy') => 'Gmail App / Web',
            str_contains($ua, 'outlook') || str_contains($ua, 'microsoft office') => 'Microsoft Outlook',
            str_contains($ua, 'thunderbird') => 'Mozilla Thunderbird',
            str_contains($ua, 'edg/') || str_contains($ua, 'edge') => 'Microsoft Edge',
            str_contains($ua, 'opr/') || str_contains($ua, 'opera') => 'Opera',
            str_contains($ua, 'chrome') => 'Google Chrome',
            str_contains($ua, 'safari') && !str_contains($ua, 'chrome') => 'Apple Safari / Mail',
            str_contains($ua, 'firefox') => 'Mozilla Firefox',
            default => 'Cliente de E-mail Padrão',
        };

        return [
            'dispositivo'         => $dispositivo,
            'navegador'           => $navegador,
            'sistema_operacional' => $so,
        ];
    }
}