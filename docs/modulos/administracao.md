# Modulo Administracao

## Finalidade

Especializar o Core para frota administrativa, viagens institucionais e uso interno por secretarias e orgaos municipais.

## Capacidades iniciais

- solicitacao de viagens institucionais;
- reserva e despacho de veiculos;
- controle de uso da frota;
- trilha auditavel de deslocamentos administrativos.

## Navegação do painel administrativo

- **Dashboard** abre a visão inicial. Em **Gestão**, abra usuários internos, supervisores ou as solicitações de gestores e supervisores. Use a tela da solicitação para consultar e registrar a aprovação no fluxo existente.
- **Operacional** concentra os atalhos para frota, motoristas, operadores e cadastros compartilhados. Os cards identificados como **Estrutura prevista** descrevem funcionalidades em planejamento.
- **Módulos** reúne os hubs de **Saúde** e **Educação**, com os cadastros próprios de cada área.
- Em **Configurações → Layout**, abra o **Mural** ou o **Hub de Módulos**. Gestores e Time Técnico Operacional têm acesso a esses editores. Administradores também podem abrir os editores de logo do motorista e do supervisor.
- Nas listagens de cadastros disponíveis, use os filtros, a paginação e a visualização do registro antes de editar ou inativar. Os campos de senha ficam fora da visualização.

O [inventário e a matriz de acesso](../../README.md#navegacao-administrativa) detalham os destinos existentes. O escopo por órgão depende da [issue #17](https://github.com/sertaodigitalorg/VEREDAS/issues/17). Os editores de Saúde e Educação também ficam em Configurações → Layout.

## Personalizar o login público

Em **Configurações → Layout**, abra **Login público** com um perfil autorizado. Selecione o idioma, escolha o logo padrão ou envie uma imagem municipal e informe o texto alternativo. Edite ou oculte o bloco lateral. Use **Prévia** para conferir a página, publique quando estiver pronta ou restaure os padrões. Consulte o histórico do editor para identificar alterações.

O login público mantém o formulário de autenticação e o manifesto administrativo. Use uma conta individual autorizada para acessar o painel. Em homologação e produção, o responsável pelo ambiente deve inventariar as contas de demonstração que possam ter sido provisionadas em versões anteriores, revisar a necessidade de cada conta e registrar a desativação ou rotação aplicável sem divulgar credenciais.

[Segurança do login #86](https://github.com/sertaodigitalorg/VEREDAS/issues/86) · [Personalização #87](https://github.com/sertaodigitalorg/VEREDAS/issues/87)

## Dashboard e painéis de monitoramento

Em **Configurações → Dashboard e painéis**, administradores podem cadastrar e manter layouts de Dashboard e painéis de TV. A TV usa endereço autenticado de leitura, tem botão **Tela cheia** e mostra indicadores agregados. A edição de uma configuração não muda as outras modalidades.

O escopo municipal usa os indicadores disponíveis no catálogo. Configurações de unidade ou operador podem ser mantidas. A prévia, a TV e o Dashboard mostram **Dados indisponíveis para este escopo** até que o Core possa aplicar os vínculos e filtrar as consultas com as regras da [issue #17](https://github.com/sertaodigitalorg/VEREDAS/issues/17). O nome do escopo é uma identificação da configuração. O acesso à administração continua restrito aos perfis autorizados no Core.

A TV atualiza os indicadores sem recarregar a página. Em caso de falha de rede, avisa que os dados podem estar desatualizados e tenta novamente ao restabelecer a conexão. Se o servidor informar sessão encerrada, acesso revogado ou painel indisponível, a TV apaga os indicadores. Use **Entrar** para iniciar outra sessão quando essa opção aparecer.
