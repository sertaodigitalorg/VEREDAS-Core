# Cenarios Reais de Teste do Core

## Objetivo

Consolidar cenarios de teste orientados a operacao real para cada modulo do Core, sempre separando:

- o que nasce ou e decidido no Core;
- o que entra em fila de sincronizacao para o Edge;
- o que retorna do Edge como evidencia operacional;
- como cada persona percebe o fluxo.

## Personas cobertas

- gestor municipal ou gestor da central;
- aluno;
- responsavel;
- motorista;
- monitor;
- paciente;
- solicitante institucional;
- tecnico de campo;
- agente de defesa civil.

## Estrutura sugerida de execucao

1. Preparar os cadastros mestres no Core.
2. Gerar a demanda operacional do dia ou da janela de atendimento.
3. Publicar a fila de sincronizacao para o Edge.
4. Executar a operacao embarcada.
5. Receber os eventos de volta em `sync_event`.
6. Auditar status final, ocorrencias e pendencias.

## Modulo Educacao

### Cenario real 1: da importacao do aluno ate o retorno para casa

#### Contexto

O municipio iniciou o ano letivo. A secretaria importa a base escolar, valida elegibilidade para transporte, monta a fila de espera, libera vaga, sincroniza a rota para o Edge e acompanha o embarque do aluno na ida e na volta.

#### Pre-condicoes

- escolas, turnos, calendarios e rotas estao cadastrados;
- o aluno possui endereco valido e responsavel associado;
- existe um veiculo e uma dupla operacional formada por motorista e monitor;
- o Edge do veiculo ja esta vinculado a uma rota escolar.

#### Passo a passo no Core

1. O gestor importa a lista de alunos matriculados da rede municipal ou cadastra manualmente o novo aluno.
2. O Core valida duplicidade por matricula, escola, turno e responsavel.
3. O gestor complementa georreferencia do aluno, ponto sugerido de embarque e necessidade especial, se existir.
4. O Core aplica as regras de elegibilidade de transporte escolar.
5. Se nao houver vaga na rota pretendida, o aluno entra em `demanda reprimida` com motivo, data e prioridade.
6. O gestor consulta a fila de espera por escola, bairro e turno.
7. Quando surge vaga, o gestor retira o aluno da fila, vincula a uma rota e define a janela de embarque.
8. O Core gera a lista esperada de embarque da ida e da volta, incluindo ponto, ordem e observacoes operacionais.
9. O gestor fecha a programacao e publica o pacote para o Edge do veiculo: alunos esperados, pontos, ordem da rota e janelas.
10. O Core registra a expedicao operacional e aguarda a confirmacao da importacao no Edge.
11. Durante a operacao, o Core recebe eventos de embarque, ausencia, chegada na escola, reembarque de retorno e desembarque em casa via `sync_event`.
12. Ao fim do dia, o gestor audita quem foi atendido, quem ficou ausente, quem permaneceu em fila e quais ocorrencias exigem tratativa manual.

#### Visao por persona

- Gestor: importa ou cadastra o aluno, trata fila de espera, publica a rota, acompanha o retorno do Edge e fecha o atendimento do dia.
- Aluno: aparece como passageiro esperado na ida e na volta, com rastreabilidade de presenca e horario real.
- Responsavel: passa a ter previsibilidade sobre a situacao da vaga, do embarque e do retorno para casa por meio do atendimento institucional associado ao Core.
- Motorista: recebe no Edge a rota consolidada aprovada pelo Core, sem precisar decidir ordem ou lista de passageiros em campo.
- Monitor: recebe lista nominal, valida presenca e registra excecoes que voltam ao Core.

#### Evidencias esperadas no Core

- aluno com status `em fila` ou `ativo na rota`;
- historico de mudanca de fila de espera para atendimento confirmado;
- expedicao enviada ao Edge com identificador da rota e do dispositivo;
- eventos em `sync_event` para embarque, ausencia, ocorrencia, entrega na escola e entrega em casa;
- painel com lista esperada versus lista realizada.

### Cenario real 2: aluno novo entra em fila no meio do semestre

1. A escola solicita inclusao de aluno transferido.
2. O gestor cadastra o aluno e tenta encaixe na rota existente.
3. O Core identifica lotacao e adiciona o aluno na fila de espera com prioridade definida.
4. O responsavel recebe o retorno institucional de que o cadastro foi aceito, mas a operacao aguarda vaga.
5. Na semana seguinte, o gestor redistribui alunos entre rotas e libera vaga.
6. O Core promove o aluno da fila para a rota ativa e agenda inicio de atendimento.
7. A proxima sincronizacao do Edge ja passa a incluir o novo aluno na lista esperada.

## Modulo Saude

### Cenario real 1: transporte agendado para tratamento recorrente

#### Contexto

Um paciente precisa de transporte recorrente para hemodialise. O Core deve priorizar o caso, montar a viagem compartilhada, informar o Edge e receber os eventos de execucao.

#### Pre-condicoes

- paciente, acompanhante e unidade de destino estao cadastrados;
- ha classificacao clinica e janela assistencial definidas;
- o veiculo sanitario esta apto para o atendimento.

#### Passo a passo no Core

1. A central de saude registra a solicitacao de transporte com origem, destino, horario e recorrencia.
2. O Core classifica a prioridade clinica e valida a documentacao minima.
3. O gestor agrupa o paciente com outros atendimentos compativeis, quando permitido.
4. O sistema aloca veiculo, equipe e janela de saida.
5. O Core publica a viagem para o Edge com a lista de pacientes, acompanhantes e restricoes operacionais.
6. Durante a execucao, o Core recebe eventos de coleta no domicilio, chegada na unidade, espera assistencial, retorno e encerramento.
7. Se houver atraso clinico ou necessidade de retorno antecipado, o gestor reprograma a viagem e republica a ordem para o Edge.
8. O dia fecha com trilha auditavel de horarios reais, no-show, acompanhante presente e quilometragem consolidada.

#### Visao por persona

- Gestor: prioriza, agrupa e reprograma o atendimento conforme condicao clinica e capacidade da frota.
- Paciente: tem uma jornada registrada desde a coleta ate o retorno, com foco em continuidade do cuidado.
- Motorista: recebe a sequencia aprovada de coletas e destinos assistenciais.
- Monitor ou acompanhante operacional: registra entrada e saida do paciente e intercorrencias.

#### Evidencias esperadas no Core

- solicitacao com prioridade clinica e recorrencia;
- viagem compartilhada ou dedicada vinculada ao veiculo;
- eventos operacionais de coleta, chegada, espera e retorno;
- fechamento com indicacao de atendimento realizado, cancelado ou reagendado.

## Modulo Administracao

### Cenario real 1: deslocamento institucional entre secretarias

1. Um solicitante institucional registra no Core uma viagem para reuniao externa.
2. O gestor aprova a demanda e reserva o veiculo.
3. O Core despacha o roteiro ao Edge com horario, condutor e passageiros autorizados.
4. O Edge executa saida, parada, chegada e retorno.
5. O Core recebe os eventos e fecha a trilha auditavel do uso da frota.

#### Visao por persona

- Solicitante institucional: cria a demanda e acompanha aprovacao.
- Gestor: autoriza, reserva e audita o uso.
- Motorista: executa o roteiro aprovado.

## Modulo Assistencia Social

### Cenario real 1: visita territorial do CRAS com transporte de beneficiario

1. A equipe social agenda uma visita com transporte de beneficiario vulneravel.
2. O Core prioriza a agenda territorial e associa tecnico responsavel, veiculo e janela.
3. O roteiro e sincronizado para o Edge com origem, destino, beneficiario e observacoes de atendimento.
4. O Edge registra embarque, chegada ao equipamento social, deslocamento de retorno e ocorrencias.
5. O Core consolida a evidencia do atendimento territorial.

#### Visao por persona

- Gestor: organiza a agenda e garante rastreabilidade da execucao.
- Beneficiario: tem o deslocamento registrado com inicio e fim do atendimento.
- Motorista: executa o roteiro territorial.

## Modulo Defesa Civil

### Cenario real 1: evacuacao preventiva por risco de alagamento

1. O centro de comando abre uma ocorrencia critica no Core.
2. O gestor prioriza familias, pontos de coleta e destino seguro.
3. O Core despacha a operacao para um ou mais Edge com ordem emergencial.
4. O Edge registra pessoas embarcadas, lotacao, rotas concluidas e entregas em abrigo.
5. O Core consolida a rastreabilidade de quem foi removido, por qual veiculo e para qual destino.

#### Visao por persona

- Agente de defesa civil: abre a ocorrencia e coordena as prioridades.
- Gestor: acompanha a evacuacao em tempo quase real.
- Motorista ou monitor: executa o transporte e registra lotacao e entrega.

## Modulo Obras

### Cenario real 1: despacho de equipe e equipamento para manutencao viaria

1. A ordem de servico e aberta no Core para uma frente de manutencao.
2. O gestor associa equipe, maquina, motorista e area de trabalho.
3. O roteiro e sincronizado para o Edge com endereco, janela e checklist operacional.
4. O Edge registra saida, chegada ao trecho, inicio de execucao, pausa, fim e retorno.
5. O Core consolida produtividade territorial, tempo de deslocamento e evidencias de campo.

#### Visao por persona

- Gestor: distribui ativos e acompanha produtividade.
- Tecnico de campo: confirma inicio e fim da atividade externa.
- Motorista: executa o deslocamento do ativo pesado.

## Criterios de aceite comuns no Core

- toda demanda nasce com identificador unico e trilha auditavel;
- mudancas de status relevantes ficam visiveis para a central gestora;
- o pacote enviado ao Edge carrega apenas o necessario para execucao local;
- eventos retornados do Edge sao idempotentes e reconciliados por `eventId`;
- fila de espera, no-show, reprogramacao e ocorrencia manual ficam explicitamente auditaveis.