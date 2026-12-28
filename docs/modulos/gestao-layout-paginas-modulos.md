# Gestão de layout das páginas públicas dos módulos

Referência funcional derivada para a [issue #84](https://github.com/sertaodigitalorg/VEREDAS/issues/84). O Acervo Institucional/Drive continua sendo a autoridade funcional; não registrar este documento como sincronização do MASTER.

## Acesso e escopo

Em **Configurações**, na seção **Layout**, abra o card **Páginas públicas de Educação e Saúde** e selecione **Saúde** ou **Educação**. Gestor, Time Técnico Operacional e Administrador podem visualizar a prévia, publicar e restaurar cada módulo. Os demais perfis são bloqueados no servidor, inclusive ao acessar a rota diretamente.

Cada módulo e idioma usa uma chave própria. Alterar Saúde não altera Educação. Novos módulos podem reutilizar o mesmo serviço, templates e editor, desde que sejam incluídos no catálogo estável do código.

## Página pública

- Saúde: `/pt_BR/modules/health`;
- Educação: `/pt_BR/modules/education`.

As duas páginas usam o mesmo template responsivo. O cabeçalho permite título, identificação, descrição e imagem institucional opcional. Sem imagem válida, a página usa o fallback padrão.

A coluna central apresenta, por configuração:

1. jornada operacional;
2. avisos recentes;
3. PWAs e canais.

Os avisos continuam dinâmicos e preservam filtros, destinos e estados vazios. A lateral direita inicia, por padrão, com **Entradas relacionadas** e depois com duas caixas institucionais. A ordem das três caixas laterais é independente da ordem das três seções centrais.

## Cards de PWA

Os cards existentes podem ter título e rótulo editados, ser ocultados e reordenados. Ocultar um card não desativa seu serviço, autenticação ou autorização.

Não é possível criar um card livre nem informar uma URL arbitrária. O resolvedor público usa `PUBLIC_PWA_*_URL` e aplica a política do ambiente. Em homologação e produção não deve emitir `localhost`; quando o destino não estiver configurado, o card visível apresenta indisponibilidade sem redirecionar para endereço inseguro.

## Fluxo de edição

1. Abra o editor do módulo e do idioma desejados.
2. Edite cabeçalho, textos, ordem, visibilidade e cards.
3. Se houver imagem, envie PNG, JPEG ou WebP permitidos. O backend revalida tipo, tamanho e conteúdo.
4. Use **Visualizar prévia**. A prévia permanece no editor e não altera a página pública.
5. Use **Salvar e publicar** para criar uma revisão vinculada ao usuário, módulo, idioma e horário.
6. Use **Restaurar padrões** com confirmação para voltar aos padrões do código sem apagar o histórico anterior.

## Segurança e persistência

- O editor usa a permissão institucional existente `ROLE_INSTITUTIONAL_CONTENT_EDITOR`.
- GET público e edição administrativa são rotas distintas.
- POSTs exigem CSRF.
- Imagens são revalidadas; a publicação não aceita SVG ou conteúdo arbitrário.
- Valores são tratados como texto no Twig, sem HTML livre.
- Publicações e restaurações são armazenadas em `public_content_revision`.
- A restauração preserva revisões anteriores e grava uma nova entrada sem personalização.

## Critérios de regressão

| Cenário | Resultado esperado |
| --- | --- |
| Saúde e Educação | Cada módulo mantém configuração e histórico independentes. |
| Usuário autorizado | Prévia, publicação e restauração concluem sem alterar o outro módulo. |
| Usuário não autorizado | UI e rota direta negam acesso. |
| Reordenação | Coluna central, lateral e cards persistem em ordens independentes. |
| PWA oculto | O card some da página pública, mas o serviço continua separado. |
| URL pública ausente | O card informa indisponibilidade; não exibe `localhost` em ambiente público. |
| Imagem inválida | Publicação é recusada e a configuração vigente permanece. |
| Sem personalização | Fallback do código é exibido. |

## Validação técnica

O teste principal é `ModulePublicContentControllerTest`. Ele cobre layout comum, ordem padrão, independência entre Saúde e Educação, prévia, publicação, restauração, imagem, papéis autorizados, bloqueio de outros perfis e ausência de `localhost`.

Relatórios da entrega e estado de homologação ficam na [issue #84](https://github.com/sertaodigitalorg/VEREDAS/issues/84) e no [PR #39](https://github.com/sertaodigitalorg/VEREDAS-Core/pull/39).

## Revalidação da candidata atual

Em 15/12/2026, sobre `48dc5c4f` de `community`, em imagem PHP 8.4.28 descartável com SQLite e fixtures sintéticas:

- `php bin/console lint:twig templates`: 63 templates válidos;
- suíte de `ModulePublicContentControllerTest`, `HubControllerTest` e `BlogPublicContentTest`: 21 testes e 510 asserções aprovados;
- o teste dirigido de `ModulePublicContentControllerTest`: 7 testes e 146 asserções aprovados sem acesso externo;
- `git diff --check`: sem erros.

O conjunto Hub necessitou somente dos metadados públicos do Iconify para renderização. A funcionalidade da #84 foi validada sem esse acesso no teste dirigido. Estes resultados revalidam a implementação mesclada; não substituem a revisão do PR, a homologação pública ou o aceite funcional no Acervo.

**PENDING_SYNC — Acervo Institucional/GPT_SOURCE/Source Pack:** este guia técnico e a descrição funcional precisam ser conciliados e versionados no MASTER após revisão e confirmação de acesso.
