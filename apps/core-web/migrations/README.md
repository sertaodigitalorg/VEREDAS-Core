# Migrações Doctrine

`Version20261211115830` é o baseline do esquema mapeado pelo Core para PostgreSQL 16.
Ele cria o esquema em bancos novos e é irreversível para evitar que um rollback remova as tabelas
da aplicação.

`Version20261214211653` é a migração incremental posterior ao baseline. Ela cria
`public_content_revision` e seu índice. É irreversível para não eliminar o histórico de publicação.

O SQL histórico de homologação foi aplicado separadamente e não deve ser executado novamente.
Em um banco existente:

1. faça e valide um backup e registre o SHA da candidata;
2. confirme o esquema com `doctrine:schema:validate` e compare-o ao mapeamento;
3. se o banco ainda não possui `public_content_revision`, registre somente o baseline;
4. se o esquema atual já contém a tabela e o índice, registre também a migração incremental;
5. sincronize os metadados antes do registro quando necessário e valide com
   `doctrine:migrations:up-to-date --fail-on-unregistered`;
6. só depois execute `doctrine:migrations:migrate` sob autorização e com a janela controlada.

Não marque uma migração como executada somente para ocultar uma divergência. A adoção deve representar
o esquema realmente observado. A automação de inicialização não cria, adota nem executa migrações
implicitamente; use os alvos `migrations-*` do Makefile e preserve o histórico de comandos.
