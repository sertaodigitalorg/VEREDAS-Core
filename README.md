# VEREDAS Core

Estrutura inicial do Core de Mobilidade Publica Inteligente.

[Governança de contribuições](docs/governanca-contribuicoes.md)

## Estrutura

- `apps/core-web`: aplicacao Symfony que concentra home inicial, backoffice em `/admin` e endpoints em `/api`.
- `docs`: documentacao funcional e arquitetural do Core.
- `infra`: infraestrutura compartilhada do ambiente central.
- `integrations`: conectores e adaptadores para sistemas externos.
- `modules`: especializacoes de negocio por dominio municipal.

## Stack inicial

- PHP 8.4.1 ou superior e Symfony 8.1, conforme as dependências do `apps/core-web`.
- Symfony no `apps/core-web`, com login, blog interno, backoffice, fixtures de desenvolvimento e frontend Twig com Bootstrap.
- os PWAs web (portal aluno, motorista, monitor, paciente) estao no repositorio dedicado `VEREDAS-PWA`.
- PostgreSQL, Redis, MQTT, PgAdmin e Ollama (IA embarcada local) via `docker-compose.yml`.

## Execucao em duas stacks Docker no WSL

- o Core roda na stack `veredas-core` em `c:/VEREDAS/VEREDAS-Core`;
- o Edge roda separadamente na stack `veredas-edge` em `c:/VEREDAS/VEREDAS-Edge`;
- o VEREDAS-PWA roda em stack separada no repositorio `https://github.com/sertaodigitalorg/VEREDAS-PWA.git`;
- o `core-web` fica publicado em `localhost:8000` para home inicial, backoffice e sincronizacao recebida do Edge.
- o `portal-aluno` passa a ser publicado pela stack VEREDAS-PWA em `localhost:4401`.
- o script unificado `c:/VEREDAS/scripts/wsl-stacks.ps1` ou `bash /mnt/c/VEREDAS/scripts/wsl-stacks.sh` opera as duas stacks no WSL.
- o `Makefile` da stack Core padroniza subida e parada individual de cada servico.
- o servico `ollama` fica publicado em `localhost:11434` por padrao para inferencia local no backoffice.

## Subida local

1. Copiar `.env.example` para `.env` na raiz do Core e preencher as credenciais e portas locais. Se ja existir um `.env`, preserve os valores atuais. O Compose le esse arquivo automaticamente e o Git o ignora.
2. Subir os servicos do Core com `docker compose up --build`.
3. Acessar o `core-web` em `http://localhost:8000/health`.
4. Acessar o `portal-aluno` em `http://localhost:4401` pela stack VEREDAS-PWA.
5. Acessar o blog/login interno do Symfony em `http://localhost:8000/pt_BR/blog` e `http://localhost:8000/pt_BR/login`.
6. Acessar o backoffice interno em `http://localhost:8000/pt_BR/admin/post/`.
7. Acessar o primeiro modulo funcional em `http://localhost:8000/pt_BR/modules/education`.

A raiz `http://localhost:8000/` renderiza em `pt_BR` como locale padrão, independentemente do idioma preferido pelo navegador. Outros idiomas continuam disponíveis por rotas explícitas, como `/en`. O código de locale usado pelo Symfony é `pt_BR`; o atributo HTML correspondente é `pt-BR`.

### Bancos locais e configuração

Os arquivos SQLite locais não fazem parte do código nem do contexto de build. Antes de atualizar uma cópia existente para uma revisão que retire os bancos do Git, preserve-os em local privado fora do checkout e confirme o backup: a troca de revisão pode remover arquivos anteriormente rastreados. Não substitua um banco existente por fixtures.

O diretório `apps/core-web/data` permanece disponível para um banco local novo. A criação do esquema e a carga de fixtures devem usar exclusivamente banco descartável e dados sintéticos; não execute esses comandos em bancos existentes. A validação de inicialização em ambiente isolado e a estratégia de migração dependem da issue VEREDAS #10.

As configurações de exemplo não são credenciais de produção. Mantenha valores reais em arquivos locais ignorados ou no mecanismo de segredos do ambiente. A retirada dos bancos da árvore não apaga o histórico Git nem comprova a ausência de dados pessoais ou segredos nas revisões anteriores. A proveniência e eventual rotação exigem revisão privada; não reescreva o histórico sem autorização.

Na auditoria estática da issue VEREDAS #7, os três SQLite rastreados foram introduzidos no commit `2b264800`; os arquivos `.env` da raiz e da aplicação foram retirados da árvore no commit `b42be805`. O `APP_SECRET` histórico da aplicação coincide com o exemplo atual. O responsável deve verificar em privado se esse valor foi usado em algum ambiente e rotacioná-lo se necessário, sem divulgá-lo. A análise não examinou o conteúdo dos bancos nem determina a origem dos dados. Os ignores evitam inclusões comuns, mas não impedem `git add -f` nem substituem uma revisão de segredos.

### Login do motorista

- o motorista acessa o PWA em `http://localhost:4402`;
- a conta pode ser criada por um administrador em `/pt_BR/admin/base-operacional/motoristas` ou por um supervisor aprovado na PWA Supervisor;
- no cadastro administrativo, CPF duplicado (apos remover a pontuacao) ou CNH igual a uma existente gera erro no formulario; as restricoes de unicidade no banco continuam necessarias. Lotacao, delegacao de cadastro e compatibilidade da CNH permanecem pendentes nas [issues #20](https://github.com/sertaodigitalorg/VEREDAS/issues/20) e [#17](https://github.com/sertaodigitalorg/VEREDAS/issues/17);
- o endpoint de autenticacao aceita CPF ou nome de usuario e requer conexao com o Core;
- a sessao registra atividade a cada 30 segundos; o painel do supervisor considera online quem sinalizou nos ultimos 2 minutos;
- apos autenticar, a lista mostra todos os veiculos cadastrados com situacao e disponibilidade; veiculos reservados nao podem ser escolhidos por outro motorista;
- antes do checklist de saida, o motorista pode trocar ou cancelar a escolha; ao concluir o checklist de retorno, o veiculo e liberado automaticamente;
- o checklist obrigatório registra quilometragem e seis fotos do veículo na saída e no retorno. A API de saída também exige a selfie em `selfie`. O retorno continua com seis fotos. Os km de retorno devem ser iguais ou superiores aos da saída;
- a API aceita nova saída até o fim da data de validade da CNH no fuso da instalação. Configure `APP_OPERATION_TIMEZONE` se o fuso municipal for diferente de `America/Sao_Paulo`. Vencimento ou ausência de data impede nova saída, preservando consulta e devolução de retirada em aberto.
- as fotos aceitam JPG, PNG ou WebP ate 8 MB cada e ficam em volume Docker privado `driver_checklist_uploads`, fora da pasta publica;
- os uploads multipart de saída e retorno aceitam `photoMetadata`, um objeto JSON com uma entrada por foto. Cada entrada contém `capturedAt` em UTC (horário informado pelo dispositivo ao adicionar a foto) e `location` com latitude, longitude e precisão em metros, ou `null` se indisponível. O Core valida os dados e grava `receivedAt` em UTC junto à evidência;
- as colunas JSON opcionais `departure_photo_metadata` e `return_photo_metadata` guardam a data, hora e localização por foto, incluindo a selfie na saída. As coordenadas ficam no banco e não são incluídas nas respostas públicas;
- `MOTORISTA_PWA_ORIGIN` limita a origem autorizada para o login e usa `http://localhost:4402` como padrao local. Em outros ambientes, configure a origem exata do PWA.

### Cadastro e aprovacao de supervisores

- o supervisor solicita acesso em `http://localhost:4403`, informando nome, CPF, telefone, e-mail, usuario e senha;
- a central recebe a solicitacao no dashboard do admin e em `/pt_BR/admin/supervisor-registrations`;
- o Admin tambem pode criar supervisores diretamente em `/pt_BR/admin/base-operacional/monitores` (menu **Supervisores**), informando perfil e credenciais;
- ao aprovar uma solicitacao da PWA, a central cria a conta de acesso e o perfil persistente nesse mesmo cadastro; perfis e acessos podem ser editados ou inativados no Admin;
- apos entrar, a PWA consulta as listas de motoristas e veículos em endpoints protegidos por sessão de supervisor;
- o acesso fica liberado apos a aprovacao da solicitacao ou a criacao direta pelo Admin;
- supervisores aprovados podem cadastrar motoristas e veículos pela PWA. `GET /api/v1/supervisor/drivers/{id}` carrega os dados de um motorista e `PUT` no mesmo endereço salva a edição. As rotas exigem origem autorizada e sessão de supervisor ativa;
- a edição nunca devolve a senha nem o hash. O campo vazio mantém a credencial. Quando houver uma nova senha, o Core grava o hash e encerra as sessões do motorista na mesma transação;
- o supervisor pode enviar uma foto de perfil ao cadastrar ou editar. Envie `POST` multipart com os campos `driver` (JSON) e `profilePhoto` (JPG, PNG ou WebP de até 2 MB) para `/api/v1/supervisor/drivers` ou `/api/v1/supervisor/drivers/{id}`, respectivamente. A foto fica na tabela `operations_driver_profile_photo`. `GET /api/v1/driver/auth/profile-photo` retorna apenas a foto do próprio motorista, mediante sessão autenticada;
- `SUPERVISOR_PWA_ORIGIN` limita a origem autorizada e usa `http://localhost:4403` como padrao local.

### Navegacao administrativa

- **Gestão** (`/pt_BR/admin/gestao`) é um hub de cards com Administradores, Gestores, Supervisores, Equipe operacional, Usuários internos, Solicitações de acesso, Órgãos e secretarias, Unidades administrativas e Cargos e funções. Gestores, Supervisores e Usuários internos reaproveitam os cadastros existentes; Solicitações de acesso abre as filas de gestores e supervisores; os demais itens ainda são estruturas previstas, sem CRUD simulado.
- **Operacional** (`/pt_BR/admin/base-operacional`) mantém somente os cadastros compartilhados de veículos, motoristas, garagens e pátios, operadores e prestadores, motivos de ocorrência e endereços operacionais. Os cards redistribuídos para Gestão e Configurações não são duplicados aqui.
- A entrada de módulos é dinâmica: sem módulo autorizado, o item é ocultado; com um módulo autorizado, o menu exibe diretamente **Saúde** ou **Educação**; com dois ou mais, exibe o menu suspenso **Módulos** somente com os módulos concedidos.
- **Configurações** (`/pt_BR/admin/configuracoes`) é um hub de cards. Em **Layout**, reúne Mural de comunicados, Hub de Módulos, Páginas públicas de Educação e Saúde e Login público; administradores também acessam Logo do motorista e Logo do supervisor. Em **Administração**, somente administradores acessam Identidade institucional, Perfis e permissões, Dispositivos Edge, Parâmetros do sistema, Integrações, Auditoria, Dashboard e painéis e Painel de Monitoramento. Perfis e permissões, Dispositivos Edge, Parâmetros do sistema, Integrações e Auditoria ainda são estruturas previstas.
- Administradores veem **Dashboard | Gestão | Operacional | Módulos | Comunicados | IA | Configurações | Conta**. Gestores sem perfil Administrador usam a mesma ordem visual, filtrada pelas permissões efetivas: **Dashboard** abre o Painel do Gestor; **Gestão** reúne Gestores, Supervisores e solicitações; **Operacional** reúne Motoristas e Veículos; em seguida aparece o módulo autorizado, quando houver, e **Configurações**. O menu legado **Gestor** não é exibido, e **Comunicados** e **IA** permanecem restritos a administradores.
- Ocultar um card ou item de menu não substitui a autorização no backend: destinos restritos continuam negados por URL direta. Administradores acessam Saúde e Educação; para os demais usuários, o acesso exige concessão ativa e não revogada, vinculada a uma organização ativa, com ação `module_access`, recurso `module` e módulo `health` ou `education`. Não há regra específica por nome, e-mail ou cargo. A filtragem fina dos registros por órgão continua tratada na issue VEREDAS #17.

#### Matriz dos acessos administrativos existentes

| Area | Administrador | Gestor | Time Tecnico Operacional | Supervisor / Usuario |
| --- | --- | --- | --- | --- |
| Dashboard | Acesso | Painel do Gestor | Redirecionado ao editor do mural | Negado |
| Gestao e Operacional | Acesso aos hubs e recursos existentes | Somente destinos permitidos no menu unificado | Negado | Negado |
| Educacao e Saude | Acesso | Somente modulo com concessao ativa `module_access` | Negado | Negado |
| Comunicados e IA | Acesso | Negado | Negado | Negado |
| Painel do Gestor e solicitacoes de gestores e supervisores | Acesso pelas rotas existentes, a partir de Gestao | Acesso | Negado | Negado |
| Configuracoes > Layout: Mural, Hub de Modulos, paginas publicas e Login publico | Acesso | Acesso | Acesso | Negado |
| Configuracoes > Administracao, logos e paineis de monitoramento | Acesso | Negado | Negado | Negado |

O acesso ao menu nao altera as verificacoes do servidor. Em Comunicados, visualizacao, edicao e exclusao continuam restritas ao autor, inclusive entre administradores. Essa regra nao comprova acesso integral a todos os comunicados; qualquer mudanca depende de revisao de autorizacao e auditoria. Os cards identificados como estrutura prevista nao sao funcionalidades de CRUD e nao simulam registros persistentes. Autorizacao por escopo, auditoria e as demais pendencias da arvore oficial seguem nas issues correspondentes.

#### Inventario dos hubs existentes

Os hubs de Gestao e Operacional exigem `ROLE_ADMIN`. Os hubs e cadastros de Educacao e Saude exigem `ROLE_ADMIN` ou concessao ativa `module_access` para o respectivo modulo em organizacao ativa. O hub de Configuracoes exige `ROLE_INSTITUTIONAL_CONTENT_EDITOR`; os cards administrativos e de logos sao exibidos somente para administradores e tambem sao negados no backend aos demais perfis. A filtragem fina por orgao permanece pendente na issue VEREDAS #17. Nos itens abaixo, `*` identifica estrutura prevista.

Os cards distinguem cadastros disponiveis de estruturas previstas. Estas ultimas apenas descrevem o dominio e nao permitem criar ou manter registros.

Os cadastros persistentes oferecem visualizacao somente de leitura a partir da listagem, alem da edicao existente; senhas nao sao exibidas. A inativacao preserva o registro, mas nao substitui auditoria ou regras de vinculo ainda pendentes nas issues #17, #18, #19 e #20.

- `/pt_BR/admin/gestao` (9): `administradores`*, `gestores`, `monitores` (Supervisores), `equipe-operacional`*, `usuarios-internos`, `solicitacoes-de-acesso`, `orgaos-secretarias`*, `unidades-administrativas`* e `cargos-funcoes`*. Gestores, Supervisores e Usuarios internos usam as rotas existentes em `/pt_BR/admin/base-operacional/{slug}`; Solicitacoes de acesso abre `/pt_BR/admin/gestao/solicitacoes-de-acesso`, com as filas existentes de gestores e supervisores.
- `/pt_BR/admin/base-operacional` (6): `veiculos`, `motoristas`, `garagens-patios`*, `operadores-prestadores`, `motivos-ocorrencia`* e `enderecos-operacionais`*.
- `/pt_BR/admin/education` (11): `alunos`, `responsaveis`, `matriculas`, `escolas`, `turmas`, `turnos`, `calendario-letivo`, `linhas-escolares`, `paradas-escolares`, `vinculos-transporte`, `solicitacoes`.
- `/pt_BR/admin/health` (5): `pacientes`, `profissionais-saude`, `unidades-saude`, `agendamentos`, `transporte-sanitario`.
- `/pt_BR/admin/configuracoes`: em Layout, Mural de comunicados, Hub de Modulos, Paginas publicas de Educacao e Saude, Login publico e, para administradores, Logo do motorista e Logo do supervisor; em Administracao, somente para administradores, Identidade institucional, `perfis-permissoes`*, `dispositivos-edge`*, `parametros-sistema`*, `integracoes`*, `auditoria`*, Dashboard e paineis e Painel de Monitoramento.

### Configuração das logos de login

As páginas administrativas `/pt_BR/admin/driver-login-branding` e `/pt_BR/admin/supervisor-login-branding` exigem perfil administrador e validam o token do formulário. As duas imagens são armazenadas separadamente no PostgreSQL, na tabela `operations_driver_login_branding`. Os logins carregam a imagem pelas rotas `/pt_BR/driver-login/logo` e `/pt_BR/supervisor-login/logo`.

### Migrações versionadas

O Core inclui o Doctrine Migrations para novas migrações em `apps/core-web/migrations`, configuradas como uma única transação quando o banco suportar. Este suporte **não executa migrações automaticamente** nem modifica o fluxo atual de publicação.

- **Idempotência de `sync_event` entre fusos (`#166`):** novos eventos gravam `content_hash` canônico (SHA-256 em UTC) na coluna não destrutiva `sync_event.content_hash` (`Version20261229000000`), garantindo idempotência independente do fuso do PHP (`America/Sao_Paulo`) e do PostgreSQL (`UTC`). Registros históricos anteriores (`content_hash IS NULL`) são preservados sem conversão automática de `occurred_at`; eventual conciliação de timestamps legados depende de avaliação explícita.

O SQL histórico do portal do gestor foi aplicado separadamente na homologação e não está registrado como uma migration Doctrine. A adoção em um banco existente exige procedimento de baseline revisado: confirmar a versão e o esquema existente, validar backup e restauração isolada e obter autorização antes de inicializar os metadados. Não reaplique o SQL histórico nem marque migrações como executadas apenas para contornar uma divergência.

Para validar a integração com PostgreSQL sintético, instale as dependências do Core e execute `bash tests/test-doctrine-migrations.sh` no WSL. O teste requer Docker, a imagem local `postgres:16` e uma imagem PHP com as extensões do Core, indicada por `CORE_MIGRATIONS_TEST_IMAGE` (padrão `veredas-core-ci:local`); não usa o banco da stack.

## Makefile da stack Core

Use dentro do WSL em `c:/VEREDAS/VEREDAS-Core`:

- `make up-all`
- `make down-all`
- `make status`
- `make logs`
- `make up-core-web`, `make down-core-web`
- `make up-db`, `make down-db`
- `make up-redis`, `make down-redis`
- `make up-mqtt`, `make down-mqtt`
- `make up-pgadmin`, `make down-pgadmin`
- `make up-ollama`, `make down-ollama`
- `make ollama-pull-model` (usa `OLLAMA_MODEL`, padrao `llama3.2:3b`)
- `make ollama-logs`

### IA embarcada no admin (`/admin/ai`)

1. Subir o Core com `make up-all` (ou no minimo `make up-ollama make up-core-web`).
2. Baixar o modelo local com `make ollama-pull-model`.
3. Acessar `http://localhost:8000/admin/ai` para testar consultas administrativas via IA local.
4. Manter `AI_ALLOW_EXTERNAL=0` para operacao com dados sensiveis.

Variaveis de ambiente relevantes:

- `AI_PROVIDER` (padrao `ollama`)
- `OLLAMA_BASE_URL` (padrao interno `http://ollama:11434`)
- `OLLAMA_MODEL` (padrao `llama3.2:3b`)
- `AI_ALLOW_EXTERNAL` (padrao `0`)

### Aliases legados

- `make up-api`, `make down-api`

### Alvos de aplicacao no container core-web

- `make core-web-shell`: abre `sh` dentro do container `core-web`.
- `make core-web-bash`: abre `bash` dentro do container `core-web`.
- `make core-web-composer`: reinstala dependencias PHP com Composer no container.
- `make core-web-console`: executa `php bin/console` no container para complementar com argumentos manuais.
- `make db-create`: cria o banco configurado se ainda nao existir.
- `make migrations-status`: mostra a versão aplicada e as migrações pendentes.
- `make migrations-migrate`: aplica somente as migrações versionadas, com confirmação operacional.
- `make migrations-validate`: falha se houver pendência ou versão desconhecida.
- `make schema-check`: valida o mapeamento e o banco sem aplicar alterações.
- `make schema-update`: encerra com erro e orienta o uso das migrações; este alvo não altera dados.
- `make fixtures-load`: recarrega os fixtures demo do Core.
- `make cache-clear`: limpa o cache Symfony.
- `make sync-events`: consulta os ultimos eventos persistidos em `sync_event`.

Uma imagem do Core não cria banco, schema, migrações ou fixtures automaticamente. Para um banco novo e
autorizado, crie a base com `make db-create`, revise `make migrations-status`, aplique
`make migrations-migrate` e valide com `make migrations-validate` e `make schema-check`. A carga de
fixtures continua separada e deve ser restrita a ambiente de desenvolvimento. Em banco existente,
siga [o procedimento de adoção](apps/core-web/migrations/README.md); não use `schema-update --force`.

Aliases legados disponiveis:

- `make api-shell`
- `make api-bash`
- `make api-composer`
- `make api-console`

## Script unificado no WSL

- `powershell -ExecutionPolicy Bypass -File c:/VEREDAS/scripts/wsl-stacks.ps1 up`
- `powershell -ExecutionPolicy Bypass -File c:/VEREDAS/scripts/wsl-stacks.ps1 status`
- `powershell -ExecutionPolicy Bypass -File c:/VEREDAS/scripts/wsl-stacks.ps1 logs`

## Credenciais demo iniciais

- `jane_admin / kitten`
- `tom_admin / kitten`
- `john_user / kitten`

Na criação interativa de contas com `app:add-user`, o nome de usuário aceita letras latinas minúsculas, ponto, hífen e sublinhado. Por exemplo, `nome.sobrenome` e `operador-municipal`. O comando pede o e-mail em um campo separado.

## Tabelas principais

- `core_user` para usuarios autenticados;
- `blog_post`, `blog_comment`, `blog_tag` e `blog_post_tag` para o mural interno;
- `sync_event` para eventos persistidos vindos do Edge.

## Fundaçao de organizações e autorização

A fundação de backend permite tipos organizacionais configuráveis, uma hierarquia com no máximo
um superior ativo, períodos históricos com autor e concessões por escopo exato
`ação + organização + módulo + recurso`. Grants ativos são avaliados individualmente; permissões
fragmentadas nunca são combinadas.

Os pontos de entrada sem interface estão nos serviços `OrganizationManager` e
`AuthorizationGrantManager` e nos comandos `app:organization:*` e `app:authorization:grant`.
Vínculos `Supervisor` usam o `User` associado. A alteração e a inativação organizacional são
serializadas no PostgreSQL para impedir ciclos concorrentes e manter coerência histórica.

### Motoristas

O motorista passa a registrar categoria de CNH, organização administrativa atual e módulo
(`education` ou `health`). As mudanças de organização geram períodos com autor e vigência; os
períodos não são apagados. A criação no admin e na API de supervisão exige uma concessão ativa e
não revogada de `driver_create` para exatamente a organização, o módulo e o recurso `driver`.

Categorias de veículo são opcionais para compatibilidade com cadastros legados. Quando informada,
uma categoria mínima é comparada de forma conservadora: E cobre B/C/D/E; D cobre B/C/D; C cobre
B/C; A permanece exclusiva. A retirada continua bloqueada com CNH vencida ou sem validade, e esse
bloqueio também impede a criação de checklist sem alterar sessão de motorista ou checklist aberto.

### Alocação temporária de motoristas

Motoristas conservam sua organização de origem e podem receber empréstimos aprovados, com período
semiaberto `[início, fim)`, motivo, aprovador e histórico de recusa/revogação. Solicitação e decisões
exigem concessões ativas e exatas na organização de destino (`driver_allocation_request`,
`driver_allocation_approve` e `driver_allocation_revoke`). A criação serializa as escritas e rejeita
sobreposição para o mesmo motorista ou veículo.

A expiração e a revogação impedem o início de novas atribuições/sessões que consumam a alocação. Não
há entidade de sessão operacional nesta fundação; a revogação não altera checklists ou sessões já
iniciadas, conforme a delimitação da issue #24.

### Sessões operacionais

A sessão operacional é independente da autenticação do motorista e do checklist de evidências. A
retirada abre uma ocorrência para motorista, veículo e escopo organizacional; a devolução encerra e
preserva a ocorrência. Aberturas usam concessão/lotação vigente, validam CNH e categoria, e bloqueiam
concorrência por motorista e veículo com ordem determinística de bloqueios no PostgreSQL e índices
parciais exclusivos. Revogação ou expiração bloqueia novas aberturas sem encerrar sessões históricas.

## Documentacao

- documentacao geral do workspace: [VEREDAS principal](https://github.com/sertaodigitalorg/VEREDAS/blob/main/README.md)
- indice geral: [docs/README.md](docs/README.md)
- arquitetura central: [docs/arquitetura/core-central.md](docs/arquitetura/core-central.md)
- canais externos PWA: [docs/arquitetura/canais-externos.md](docs/arquitetura/canais-externos.md)
- integracoes institucionais: [docs/integracoes/README.md](docs/integracoes/README.md)
- especializacoes de negocio: [docs/modulos/README.md](docs/modulos/README.md)
- cenarios especificos do Core: [docs/modulos/cenarios-reais-teste.md](docs/modulos/cenarios-reais-teste.md)
- sincronizacao com o Edge: [docs/sincronizacao/edge-core.md](docs/sincronizacao/edge-core.md)
