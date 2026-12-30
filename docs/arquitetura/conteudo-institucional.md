# Conteúdo institucional do mural

O Core publica os textos institucionais do mural em `/pt_BR/blog/`. O editor fica em **Configurações**, na seção **Layout**, no card **Mural de comunicados** e grava a configuração no PostgreSQL. A primeira página configurável é o mural de comunicados em português do Brasil.

## Arquitetura e templates

- `BlogPublicContentController` atende GET e POST em `/pt_BR/admin/layout/mural`. O GET carrega os valores vigentes e o histórico. O POST processa prévia, publicação ou restauração.
- `BlogPublicContent` define os campos e resolve o conteúdo da página `blog` pelo idioma da requisição. A publicação é gravada para `pt_BR`.
- `BlogController::index()` resolve esses textos para a resposta HTML. O RSS continua vindo do fluxo de posts e recebe seu próprio template XML. O cache compartilhado atual do índice tem duração de até 10 segundos.
- `blog/_public_heading.html.twig` e `blog/_public_cards.html.twig` são usados no mural e na prévia. O Twig controla o layout e escapa os valores. O filtro `nl2br` mantém as quebras de linha com escape.

## Persistência e valores padrão

A entidade `PublicContentRevision` mapeia a tabela `public_content_revision`. Cada revisão guarda o identificador, a chave da página, o locale, o conteúdo JSON, o identificador de usuário e a data no servidor. O índice `public_content_page_locale_revision` cobre página, locale e ID.

O editor acrescenta uma revisão a cada publicação ou restauração. A leitura usa o maior ID da página e do locale. A prévia renderiza os valores enviados na própria tela e não grava alterações. Uma restauração confirmada registra uma revisão com conteúdo nulo. O histórico permanece no banco, e a interface exibe as dez revisões mais recentes.

Os valores padrão versionados estão em `BlogPublicContent::FIELDS`. São usados quando a página e o locale não têm revisão ou quando a revisão vigente é uma restauração. Se faltar uma chave em uma revisão anterior, o leitor usa o padrão da chave. A edição exige conteúdo válido em todos os sete campos. Uma submissão vazia é rejeitada.

| Chave | Uso | Limite |
| --- | --- | --- |
| `eyebrow` | Identificação do mural | 80 caracteres |
| `title` | Título do mural | 140 caracteres |
| `description` | Descrição introdutória | 1.000 caracteres |
| `quickTitle` | Título do primeiro cartão | 100 caracteres |
| `quickText` | Corpo do primeiro cartão | 2.000 caracteres |
| `aboutTitle` | Título do segundo cartão | 100 caracteres |
| `aboutText` | Corpo do segundo cartão | 2.000 caracteres |

## Permissões e segurança

`ROLE_INSTITUTIONAL_CONTENT_EDITOR` autoriza abrir o editor, criar prévias, publicar e restaurar. O Symfony concede essa permissão por hierarquia aos perfis Administrador, Gestor e Time Técnico Operacional. O menu usa a mesma permissão, e o controlador a verifica também em requisições diretas. Gestor e Time Técnico Operacional são encaminhados ao editor quando acessam o painel interno sem o papel administrativo.

As ações POST exigem token CSRF válido. A restauração exige confirmação explícita no servidor. A validação rejeita campos vazios, formatos que não sejam texto UTF-8, caracteres de controle não permitidos e valores que excedam o limite. Texto que se pareça com HTML é exibido como texto. O histórico identifica o autor pelas credenciais da sessão.

O Gestor reutiliza `ROLE_MANAGER`, já usado pelo cadastro e pela autenticação do portal. O Time Técnico Operacional ainda não tinha um identificador no RBAC do Core. A entrega introduz `ROLE_OPERATIONS_TECHNICIAN`, que pode ser atribuído pelo cadastro administrativo de usuários internos ou pela opção `--operations-technician` de `app:add-user`. Ambos recebem somente a permissão de edição institucional por essa regra de hierarquia. A implantação deve confirmar quais contas pertencem ao Time Técnico Operacional antes de atribuir o perfil. A alteração não reclassifica contas existentes.

## Atualização do esquema e verificação

O Core usa migrações Doctrine versionadas. A migração `Version20261214211653` adiciona a tabela e seu índice, sem preenchimento inicial obrigatório. No ambiente de teste, valide o plano com `make migrations-status` e `make migrations-validate`; a inicialização Docker não aplica migrações. Na homologação, confirme backup, versão registrada e presença da tabela antes de testar o editor. Preserve os dados ao atualizar e mantenha as revisões durante a validação.

O teste `tests/Controller/BlogPublicContentTest.php` cobre padrões, prévia, publicação, restauração, permissões, CSRF, escape e regressão do mural. Em uma base isolada no Docker, o conteúdo publicado permaneceu após reinício do PHP e execução da atualização do esquema. O teste depois da publicação em homologação segue registrado na issue.

## Como estender para outra página

1. Defina uma chave estável de página, os idiomas editáveis e os campos, limites e valores padrão versionados.
2. Use a mesma tabela de revisões e filtre a leitura e a auditoria pela chave da página e pelo locale. Passe a chave e o locale da edição de forma controlada pela rota ou pelo serviço.
3. Compartilhe os parciais Twig entre a prévia e a página pública. Aplique validação no servidor e mantenha o escape na renderização.
4. Use a permissão de edição institucional, CSRF e confirmação da restauração. Teste padrões, prévia, escrita, restauração e isolamento entre páginas e idiomas.

[ADR-0002 — Revisões de conteúdo institucional](0002-revisoes-conteudo-institucional.md) · [Issue #82](https://github.com/sertaodigitalorg/VEREDAS/issues/82) · [PR #22](https://github.com/sertaodigitalorg/VEREDAS-Core/pull/22)

## Login público

O editor autenticado do login usa a permissão institucional no Core. A publicação é versionada por idioma no armazenamento de conteúdo institucional. A prévia mantém a proposta separada do conteúdo exibido aos visitantes. O sanitizador limita o HTML e os protocolos permitidos. As imagens municipais passam pela validação de arquivo e o tema padrão fornece fallback. A personalização afeta a apresentação da página. A autenticação e o manifesto administrativo seguem seus fluxos próprios.
