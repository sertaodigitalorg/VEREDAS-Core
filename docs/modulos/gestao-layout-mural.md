# Gestão de layout do mural público

Referência funcional derivada para revisão da [issue #82](https://github.com/sertaodigitalorg/VEREDAS/issues/82). O [Manual do Usuário no Google Drive](https://docs.google.com/document/d/1Qz5FKruMFAfu6XgFbEFeb5F335fozN1o8owqgW0hWEY/edit) é a referência funcional oficial.

## Perfis e navegação

| Perfil | Acesso |
| --- | --- |
| Gestor | Abre **Configurações** e, na seção **Layout**, o card **Mural de comunicados**; edita, visualiza a prévia, publica e restaura os textos. |
| Time Técnico Operacional | Usa o mesmo menu e tem as mesmas ações no editor do mural. |
| Administrador | Mantém acesso às ações do editor e à navegação administrativa. |
| Demais usuários | Podem consultar o mural público. O editor fica restrito aos perfis acima. |

O editor identifica a página como **Mural de comunicados**, em português do Brasil (`pt_BR`). Visitantes acessam a página pública em `/pt_BR/blog/`, sem login.

## Regras de negócio

- O editor inclui sete campos obrigatórios. São eles identificação, título, descrição, título e texto do cartão **Leitura rápida**, título e texto do cartão **Sobre o Core Web**.
- Os textos aceitam conteúdo simples dentro dos limites de cada campo. O editor rejeita valores em branco, inválidos ou acima do limite, sem publicar a solicitação.
- A versão publicada é comum a todos os visitantes do mural naquele idioma. Cada publicação ou restauração fica registrada com usuário e data.
- Uma instalação sem personalização vigente exibe os textos padrão. A restauração confirmada volta a publicar os padrões e preserva as revisões anteriores no histórico.
- A listagem, a leitura de posts e o RSS continuam disponíveis pelos caminhos do mural.

## Fluxos de uso

### Editar, visualizar e publicar

1. Entre no Core com um perfil autorizado, abra **Configurações** e, na seção **Layout**, o card **Mural de comunicados**.
2. Revise os sete campos do mural e edite os textos desejados.
3. Clique em **Visualizar prévia**. Confira a aparência e o conteúdo proposto. O mural público continua apresentando a versão publicada.
4. Clique em **Salvar e publicar**. Verifique a confirmação no editor e abra o mural público para conferir os textos gravados.
5. Se aparecer uma mensagem de validação, corrija os campos indicados e envie novamente.

### Restaurar os valores padrão

1. Abra **Restaurar textos padrão** na própria tela de gestão.
2. Marque **Confirmo a publicação dos textos padrão do mural**.
3. Clique em **Restaurar e publicar**. Confirme os textos no mural público e a nova entrada em **Últimas alterações**.

## Critérios de aceite

| Cenário | Resultado esperado |
| --- | --- |
| Acesso com Gestor ou Time Técnico Operacional | O hub **Configurações**, na seção **Layout**, contém o card **Mural de comunicados**, e o editor permite as quatro ações de conteúdo. |
| Acesso de usuário comum | O editor e suas ações diretas permanecem bloqueados. |
| Primeira visita sem personalização | A página mostra os textos padrão com acentuação de pt_BR e segue acessível a visitantes. |
| Prévia e publicação | A prévia fica no editor. Salvar reflete no mural público, sem nova publicação de código. |
| Persistência | O conteúdo continua disponível após reiniciar o Core e atualizar a implantação. |
| Campo em branco ou inválido | A tela informa o problema e mantém o conteúdo público vigente. Texto semelhante a HTML aparece como texto. |
| Restauração | A ação exige confirmação, volta aos padrões e registra a decisão no histórico. |
| Regressão do mural | Listagem, estado sem posts, RSS, navegação, autenticação e layout responsivo continuam operando. |

Os testes locais e a verificação ainda pendente em homologação estão na [issue #82](https://github.com/sertaodigitalorg/VEREDAS/issues/82) e no [PR #22](https://github.com/sertaodigitalorg/VEREDAS-Core/pull/22). [Guia técnico](../arquitetura/conteudo-institucional.md)
