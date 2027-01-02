# Modulo Administracao

## Finalidade

Especializar o Core para frota administrativa, viagens institucionais e uso interno por secretarias e orgaos municipais.

## Capacidades iniciais

- solicitacao de viagens institucionais;
- reserva e despacho de veiculos;
- controle de uso da frota;
- trilha auditavel de deslocamentos administrativos.

## Navegação do painel administrativo

- **Dashboard** abre a visão inicial.
- **Gestão** abre um hub de cards com Administradores, Gestores, Supervisores, Equipe operacional, Usuários internos, Solicitações de acesso, Órgãos e secretarias, Unidades administrativas e Cargos e funções. Use **Solicitações de acesso** para abrir as filas de gestores e supervisores e registrar a aprovação no fluxo existente. Cards identificados como **Estrutura prevista** ainda não têm cadastro próprio.
- **Operacional** concentra somente veículos, motoristas, garagens e pátios, operadores e prestadores, motivos de ocorrência e endereços operacionais. Os cards identificados como **Estrutura prevista** descrevem funcionalidades em planejamento.
- A entrada de módulos é dinâmica e resolvida no servidor a partir das autorizações efetivas: sem módulo autorizado, o item é ocultado; com um módulo autorizado, o menu exibe diretamente **Saúde** ou **Educação**; com dois ou mais, exibe o menu suspenso **Módulos** somente com os módulos concedidos. Cada módulo abre o hub com os cadastros próprios da área.
- **Configurações** abre um hub de cards. Na seção **Layout**, abra **Mural de comunicados**, **Hub de Módulos**, **Páginas públicas de Educação e Saúde** ou **Login público**. Gestores e Time Técnico Operacional têm acesso a esses editores. Administradores também acessam **Logo do motorista**, **Logo do supervisor** e a seção **Administração**, com Identidade institucional, Perfis e permissões, Dispositivos Edge, Parâmetros do sistema, Integrações, Auditoria, Dashboard e painéis e Painel de Monitoramento.
- Administradores veem a estrutura completa **Dashboard | Gestão | Operacional | Módulos | Comunicados | IA | Configurações | Conta**. Gestores sem perfil Administrador usam a mesma ordem visual, filtrada pelas permissões efetivas: **Dashboard** abre o Painel do Gestor; **Gestão** reúne Gestores, Supervisores e as solicitações de gestores e supervisores; **Operacional** reúne Motoristas e Veículos; em seguida aparece o módulo autorizado, quando houver, e **Configurações**. O menu legado **Gestor** não é exibido, e **Comunicados** e **IA** permanecem restritos a administradores.
- Nas listagens de cadastros disponíveis, use os filtros, a paginação e a visualização do registro antes de editar ou inativar. Os campos de senha ficam fora da visualização.

O [inventário e a matriz de acesso](../../README.md#navegacao-administrativa) detalham os destinos existentes. Ocultar um item de menu ou card não substitui a permissão no servidor: destinos restritos continuam negados por URL direta.

### Concessão dinâmica de módulo

Administradores acessam Saúde e Educação. Para os demais usuários, o acesso a um módulo exige uma concessão ativa e não revogada, vinculada a uma organização ativa, com ação `module_access`, recurso `module` e módulo `health` ou `education`. As concessões são avaliadas individualmente e nunca combinadas para ampliar acesso; não há regra específica por nome, e-mail ou cargo. A revogação ou o fim da vigência remove o item do menu e nega o acesso direto ao hub e aos cadastros do módulo.

Na implantação inicial, a Secretaria de Saúde de Marizópolis recebe a concessão `module_access` para `health` em sua organização, enquanto o administrador do sistema mantém acesso integral. Educação e outros municípios usarão o mesmo mecanismo, conforme a estrutura de cada município. Exemplo genérico de concessão pelo comando existente:

```bash
php bin/console app:authorization:grant create <usuario> <organizacao_id> module_access health module <autor>
```

A concessão libera o hub e os cadastros do módulo autorizado. A filtragem dos registros por órgão e demais regras finas de escopo continuam dependentes da [issue #17](https://github.com/sertaodigitalorg/VEREDAS/issues/17) e não devem ser presumidas a partir da exibição do menu.

## Personalizar o login público

Em **Configurações**, na seção **Layout**, abra **Login público** com um perfil autorizado. Selecione o idioma, escolha o logo padrão ou envie uma imagem municipal e informe o texto alternativo. Edite ou oculte o bloco lateral. Use **Prévia** para conferir a página, publique quando estiver pronta ou restaure os padrões. Consulte o histórico do editor para identificar alterações.

O login público mantém o formulário de autenticação e o manifesto administrativo. Use uma conta individual autorizada para acessar o painel. Em homologação e produção, o responsável pelo ambiente deve inventariar as contas de demonstração que possam ter sido provisionadas em versões anteriores, revisar a necessidade de cada conta e registrar a desativação ou rotação aplicável sem divulgar credenciais.

[Segurança do login #86](https://github.com/sertaodigitalorg/VEREDAS/issues/86) · [Personalização #87](https://github.com/sertaodigitalorg/VEREDAS/issues/87)

## Dashboard e painéis de monitoramento

Em **Configurações**, na seção **Administração**, abra **Dashboard e painéis** para cadastrar e manter layouts de Dashboard e painéis de TV. A TV usa endereço autenticado de leitura, tem botão **Tela cheia** e mostra indicadores agregados. A edição de uma configuração não muda as outras modalidades.

O escopo municipal usa os indicadores disponíveis no catálogo. Configurações de unidade ou operador podem ser mantidas. A prévia, a TV e o Dashboard mostram **Dados indisponíveis para este escopo** até que o Core possa aplicar os vínculos e filtrar as consultas com as regras da [issue #17](https://github.com/sertaodigitalorg/VEREDAS/issues/17). O nome do escopo é uma identificação da configuração. O acesso à administração continua restrito aos perfis autorizados no Core.

A TV atualiza os indicadores sem recarregar a página. Em caso de falha de rede, avisa que os dados podem estar desatualizados e tenta novamente ao restabelecer a conexão. Se o servidor informar sessão encerrada, acesso revogado ou painel indisponível, a TV apaga os indicadores. Use **Entrar** para iniciar outra sessão quando essa opção aparecer.
