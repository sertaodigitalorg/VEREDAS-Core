# Migrações Doctrine

`Version20261211115830` é o baseline do esquema mapeado pelo Core para PostgreSQL 16.
Ele cria o esquema em bancos novos e é irreversível para evitar que um rollback remova as tabelas
da aplicação.

`Version20261214211653` é a migração incremental posterior ao baseline. Ela cria
`public_content_revision` e seu índice. É irreversível para não eliminar o histórico de publicação.

O SQL histórico de homologação foi aplicado separadamente e não deve ser executado novamente.
Em um banco existente, primeiro faça e valide um backup, confirme `doctrine:schema:validate` e
revise a equivalência do esquema. Só então sincronize os metadados e registre este baseline como
executado com `doctrine:migrations:version 'DoctrineMigrations\Version20261211115830' --add`.
Não execute `doctrine:migrations:migrate` nesse banco antes do registro: o baseline criaria tabelas
já existentes. A automação de deploy não deve criar esse baseline implicitamente.

`Version20261214190000` é aditiva e cria somente as tabelas da fundação de organizações e
autorizações. Não altera nem migra dados existentes. Aplique-a apenas em ambiente preparado, com o
baseline já registrado e backup validado.

`Version20261214200300` depende da versão de organizações e adiciona somente colunas opcionais ao
motorista/veículo e uma tabela de períodos de lotação. Dados legados permanecem sem organização ou
categoria até revisão administrativa; a criação nova exige ambos.

`Version20261214203000` cria alocações temporárias com período semiaberto, aprovação, recusa e
revogação auditadas. Ela depende das organizações, dos motoristas e dos veículos existentes. A
proteção contra sobreposição é serializada na aplicação PostgreSQL; consultas e histórico permanecem
preservados após expiração ou revogação.

`Version20261214204000` cria sessões operacionais distintas das sessões de autenticação. A abertura
liga o checklist à sessão, enquanto índices parciais PostgreSQL impedem duas sessões ativas para o
mesmo motorista ou veículo. O histórico permanece após devolução.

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
