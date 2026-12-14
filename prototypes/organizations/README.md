# Protótipo isolado — organizações

Código experimental para revisão da [VEREDAS #16](https://github.com/sertaodigitalorg/VEREDAS/issues/16), sem integração com a aplicação. O SQL é uma fixture de teste, não uma migração; use apenas um PostgreSQL descartável e vazio. Não iniciar o Core com este código nem aplicá-lo a bases existentes.

O protótipo permite criar tipos e organizações, reparentar e inativar, com um superior direto, histórico de superior e bloqueio transacional comum antes das leituras e escritas. Raízes têm período com superior nulo. Não há edição retroativa nem reativação. O autor é um identificador sintético informado pelo teste, não uma identidade autenticada.

O cenário sintético de #17/#20 usa sujeitos e concessões fictícios com escopo exato para demonstrar cadastro e delegação de cadastro. É apenas uma experiência isolada: não é um autorizador geral, não conecta contas reais e não protege os canais administrativos ou APIs existentes.

Este desenho não garante proteção contra SQL direto ou outros caminhos de escrita; ainda precisa de mecanismo de aplicação e revisão independente. Faltam controle de acesso real, interface, integração com o Core e com as issues #17, #18 e #20, política histórica definitiva e migração revisada. Não aprova o ADR nem libera merge ou implantação. Drive e GPT_SOURCE permanecem PENDING_SYNC.

## Testes

Com PHP 8.4, PHPUnit do Core e PostgreSQL descartável vazio, configure `PROTOTYPE_DATABASE_DSN` com um DSN PDO PostgreSQL e `PGUSER`/`PGPASSWORD` com credenciais sintéticas. Execute, a partir da raiz do Core:

```text
apps/core-web/vendor/bin/phpunit --no-configuration prototypes/organizations/tests/OrganizationPrototypeTest.php
```

O teste cria tabelas na base informada e inicia processos para ensaiar concorrência. Nunca aponte para uma base existente.
