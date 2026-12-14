# Migrações Doctrine

`Version20261211115830` é o baseline do esquema mapeado pelo Core para PostgreSQL 16.
Ele cria o esquema em bancos novos e é irreversível para evitar que um rollback remova as tabelas
da aplicação.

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
