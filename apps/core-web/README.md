# Core Web

Aplicacao Symfony principal do VEREDAS Core.

## Frontend

O frontend do `core-web` usa Twig com Bootstrap como base visual. A interface foi ajustada para uma linguagem mais moderna de painel administrativo, inspirada em produtos como o Tabler, sem trocar a stack principal do Symfony.

Todos os ícones Tabler usados pelos templates ficam versionados em
`assets/icons/tabler`, com a licença correspondente no mesmo diretório. Novos
ícones devem ser adicionados localmente e cobertos por `LocalIconCoverageTest`;
a renderização da aplicação não pode depender do serviço remoto Iconify.

## O que esta pronto

- autenticacao por formulario;
- blog interno reutilizado como mural de avisos e atualizacoes;
- backoffice interno em `/pt_BR/admin`;
- endpoints JSON do Core para metadados, avisos e sincronizacao Edge;
- fixtures para popular usuarios, posts e comentarios;
- bootstrap local para PostgreSQL no ambiente do Core.

## Cadastro de gestores

- No Portal do Gestor, selecione **Solicitar cadastro como gestor** e informe sua função.
- No acesso interno do Core, abra **Gestão → Solicitações de acesso → Solicitações de gestores** para consultar a função informada e aprovar ou recusar a solicitação. Somente administradores podem decidir por esse hub; o perfil Gestor mantém seu Painel do Gestor e as filas permitidas.
- A aprovação cria uma conta com perfil de gestor. A pessoa pode então entrar no Portal do Gestor com a senha definida no cadastro.

O Core identifica a origem do portal por `MANAGER_PWA_ORIGIN`. O esquema local adiciona a coluna `manager_request` à tabela de solicitações, com o valor padrão que preserva os cadastros de supervisores existentes.

## Conteúdo do mural público

No Core, entre como administrador, gestor ou integrante do Time Técnico Operacional, abra **Configurações** e, na seção **Layout**, o card **Mural de comunicados**. O editor inicial cobre o mural em português do Brasil. **Visualizar prévia** mantém as alterações na tela do editor. **Salvar e publicar** substitui os textos exibidos no mural. Todos os sete campos exigem texto simples dentro do limite exibido pelo formulário. Para retornar aos textos padrão, marque a confirmação e clique em **Restaurar e publicar**.

Os textos iniciais ficam em `BlogPublicContent::FIELDS`. A tabela `public_content_revision` guarda cada publicação e restauração com página, idioma, usuário e horário. A restauração registra uma revisão sem conteúdo personalizado e preserva o histórico. A inicialização do Core cria a tabela pelo processo de atualização do esquema já usado na aplicação.

Para adicionar outra página, defina uma chave de página estável, seus campos e valores padrão. Consulte e grave revisões filtradas pela chave e pelo idioma. Compartilhe os parciais Twig entre a página e a prévia, validando os campos antes da gravação e usando o escape do Twig. Aplique ROLE_INSTITUTIONAL_CONTENT_EDITOR e proteja as ações com CSRF. A equipe técnica pode provisionar o perfil do Time Técnico Operacional com a opção --operations-technician do comando app:add-user.

Consulte o [guia técnico do conteúdo institucional](../../docs/arquitetura/conteudo-institucional.md) para arquitetura, atualização de esquema e procedimentos de extensão.

## Layout público de Saúde e Educação

Em **Configurações**, na seção **Layout**, abra **Páginas públicas de Educação e Saúde** e use os editores independentes de **Saúde** e **Educação** para personalizar cabeçalho, imagem opcional, jornada, avisos, PWAs/canais, entradas relacionadas e caixas institucionais. A prévia não publica; publicar e restaurar criam revisões auditadas. Gestor, Time Técnico Operacional e Administrador são autorizados; o backend bloqueia os demais perfis.

Consulte o [guia funcional das páginas de módulo](../../docs/modulos/gestao-layout-paginas-modulos.md) para os fluxos, critérios, ordens independentes e política de URLs públicas.

## Endpoints relevantes

O Hub de Módulos usa endereços públicos configuráveis para os PWAs. Consulte o [guia técnico do Hub](../../docs/arquitetura/hub-publico-configuravel.md) para configurar os destinos em cada ambiente.

- `GET /health`
- `GET /pt_BR/admin/post/`
- `GET /api/v1/meta`
- `GET /api/v1/notices`
- `GET /api/v1/notices/{slug}`
- `POST /api/v1/sync`
- `GET /pt_BR/blog`
- `GET /pt_BR/login`

## Execucao principal no WSL Docker

1. No WSL, copiar `.env.example` da raiz do repositório para `.env` se ainda nao existir.
2. Subir a stack a partir da raiz com `docker compose up --build`.
3. O servico `db` cria automaticamente o banco `veredas_core` e o usuario `veredas` com a senha definida em `.env`.
4. O servico `core-web` recebe `DATABASE_URL` via `docker-compose.yml` e espera o banco ficar saudavel. Banco, migrações e fixtures não são alterados automaticamente: execute os alvos `db-create`, `migrations-*`, `schema-check` e `fixtures-load` somente no ambiente autorizado.
5. A aplicacao fica disponivel em `http://localhost:8000`, o `portal-aluno` em `http://localhost:4200`, o pgAdmin em `http://localhost:5050` e o PostgreSQL publicado no host em `localhost:55432` por padrao para evitar conflito com outras stacks.

## Execucao fora do Docker

Esse modo passa a ser secundario. Se precisar rodar a API fora do container, defina explicitamente `DATABASE_URL` para o host/porta desejados no ambiente local, porque o fluxo padrao do projeto assume o PostgreSQL do Docker no hostname `db`.

O Symfony carrega os padroes compartilhados de `.env.dist` quando nao existe um `.env` nesta pasta. Copie `.env.local.example` para `.env.local` e preencha seus valores para executar fora do Docker. Use o `.env` da raiz do Core para configurar o Compose. Os arquivos locais sao ignorados pelo Git.

## Dados sintéticos locais

As fixtures de desenvolvimento e teste só são carregadas nos ambientes `dev` e
`test`. A tela pública de login não publica contas, senhas, atalhos de
preenchimento ou comandos internos. Contas de ambientes compartilhados devem
ser provisionadas pelo procedimento operacional autorizado.
