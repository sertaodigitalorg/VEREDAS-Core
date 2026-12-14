# Hub público configurável

## Persistência e apresentação

O Hub em `/{locale}/modules` lê a configuração pela chave `modules_hub` e pelo idioma da rota. A gestão usa o RBAC de conteúdo institucional e o mesmo armazenamento de revisões do mural. Os padrões do Hub estão em `HubPublicContent`. Cada publicação ou restauração acrescenta uma revisão com usuário e data. A restauração grava uma revisão sem personalização, e o histórico anterior continua disponível.

`PublicContentStore` centraliza a leitura e a auditoria para Mural e Hub. Os parciais Twig compartilham a apresentação do Hub entre o público e a prévia. A ordem dos blocos e a ordem dos cartões de cada bloco são gravadas separadamente. A configuração visual de cada cartão é separada de seus destinos e ícones, definidos pelo catálogo e pelo ambiente.

O cabeçalho aceita PNG, JPEG ou WebP com até 1 MB e 2048 × 2048 pixels e exige texto alternativo. O servidor confere tipo e dimensões pelos bytes. A imagem validada é armazenada na revisão e apresentada como imagem com MIME permitido. A prévia usa um rascunho temporário da sessão. A publicação registra a imagem com o restante do conteúdo. Os textos são escapados em Twig e as requisições de edição exigem CSRF.

## Implantação e configuração dos destinos

Configure os destinos no ambiente do **Core Web**, inclusive quando os PWAs forem servidos sob um prefixo da mesma origem. A configuração por serviço evita usar a origem de CORS ou parâmetros do visitante como destino do Hub.

| Variável | Cartão |
| --- | --- |
| `PUBLIC_PWA_STUDENT_URL` | Portal do Aluno |
| `PUBLIC_PWA_DRIVER_URL` | PWA do Motorista |
| `PUBLIC_PWA_SUPERVISOR_URL` | PWA Supervisor |
| `PUBLIC_PWA_MANAGER_URL` | Portal do Gestor |
| `PUBLIC_PWA_ALLOW_LOCAL` | Use `1` somente no desenvolvimento local. Homologação e produção usam `0`. |

- Para a mesma origem, use um caminho iniciado por uma barra, como `/canais/aluno/`, incluindo o prefixo implantado.
- Para outra origem, informe um URL HTTPS público completo, como `https://gestor.example.org/portal/`. Os exemplos são sintéticos. Na implantação, use os endereços efetivamente roteados.
- Para desenvolvimento, copie os valores correspondentes de `.env.example` para a configuração local do Compose. Ao alterar as variáveis, recrie o serviço Core Web conforme o procedimento do ambiente.
- Destinos vazios, inseguros ou internos deixam o canal visível com a mensagem **Canal indisponível neste ambiente**, sem link. Os URLs de autenticação e CORS continuam sendo administrados por suas variáveis próprias.

## Atualização, operação e rollback

O Hub reutiliza `public_content_revision`, criada pela implantação do mural. Esta ampliação não altera o esquema. Ao promover as duas entregas juntas, aplique o esquema da #82 pelo procedimento do Core. Antes da atualização, confirme o backup do PostgreSQL e registre os quatro URLs configurados. Preserve a tabela e as personalizações durante a troca de imagem da aplicação.

Após implantação, abra o Hub em HTTPS e confira cada cartão com seu prefixo e destino real. Valide a ausência de links a hosts locais ou internos. Com um perfil autorizado e dados de teste, confira prévia, edição, visibilidade, as duas ordens, imagem, auditoria, restauração e isolamento por idioma. Confira também a regressão do mural e o acesso a Saúde e Educação.

Para reverter a aplicação, volte à imagem e às variáveis da candidata anterior. Preserve as revisões para a próxima implantação. Em caso de recuperação do banco, siga o procedimento de backup do ambiente.

[Fluxo funcional do Hub](../modulos/gestao-layout-hub.md) · [Issue #82](https://github.com/sertaodigitalorg/VEREDAS/issues/82)
