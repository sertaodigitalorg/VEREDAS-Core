<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Education;

use App\Entity\Education\AcademicCalendar;
use App\Entity\Education\ClassGroup;
use App\Entity\Education\Enrollment;
use App\Entity\Education\Guardian;
use App\Entity\Education\School;
use App\Entity\Education\SchoolLine;
use App\Entity\Education\SchoolStop;
use App\Entity\Education\Shift;
use App\Entity\Education\Student;
use App\Entity\Education\TransportLink;
use App\Entity\Education\TransportRequest;
use App\Entity\Health\Appointment;
use App\Entity\Health\HealthProfessional;
use App\Entity\Health\HealthUnit;
use App\Entity\Health\Patient;
use App\Entity\Health\SanitaryTransport;
use App\Entity\Operations\Driver;
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\TransportOperator;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Entity\User;

final class RegistryCatalog
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private const EDUCATION_REGISTRIES = [
        'alunos' => [
            'entity' => Student::class,
            'title' => 'Alunos',
            'description' => 'Cadastro mestre dos estudantes atendidos pelo transporte e pelas rotinas operacionais da educacao.',
            'icon' => 'tabler:school',
            'fields' => [
                ['property' => 'codeInternal', 'label' => 'Codigo interno', 'type' => 'text', 'required' => true],
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'birthDate', 'label' => 'Data de nascimento', 'type' => 'date', 'required' => true],
                ['property' => 'school', 'label' => 'Escola', 'type' => 'entity', 'class' => School::class, 'choice_label' => 'unitName', 'required' => true],
                ['property' => 'classGroup', 'label' => 'Turma', 'type' => 'entity', 'class' => ClassGroup::class, 'choice_label' => 'code', 'required' => true],
                ['property' => 'shift', 'label' => 'Turno', 'type' => 'entity', 'class' => Shift::class, 'choice_label' => 'name', 'required' => true],
                ['property' => 'enrollmentStatus', 'label' => 'Situacao da matricula', 'type' => 'choice', 'required' => true, 'choices' => ['Ativa', 'Pendente', 'Em fila', 'Inativa']],
            ],
            'dependencies' => ['Escolas', 'Turmas', 'Turnos', 'Responsaveis'],
            'list' => ['display' => 'fullName', 'reference' => 'codeInternal', 'context' => 'school.unitName'],
            'search' => ['fullName', 'codeInternal', 'school.unitName', 'classGroup.code', 'shift.name'],
            'sorts' => ['display' => 'fullName', 'reference' => 'codeInternal', 'context' => 'school.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'responsaveis' => [
            'entity' => Guardian::class,
            'title' => 'Responsaveis',
            'description' => 'Vincula pais, maes ou responsaveis legais aos alunos e registra contatos para comunicacao e autorizacoes.',
            'icon' => 'tabler:users',
            'fields' => [
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'cpf', 'label' => 'CPF', 'type' => 'text', 'required' => true],
                ['property' => 'phone', 'label' => 'Telefone', 'type' => 'text', 'required' => true],
                ['property' => 'address', 'label' => 'Endereco', 'type' => 'text', 'required' => false],
                ['property' => 'kinship', 'label' => 'Grau de parentesco', 'type' => 'choice', 'required' => true, 'choices' => ['Mae', 'Pai', 'Avo', 'Ava', 'Tutor legal', 'Outro']],
                ['property' => 'primaryContact', 'label' => 'Contato principal', 'type' => 'boolean_choice', 'required' => true],
            ],
            'dependencies' => ['Alunos', 'Enderecos operacionais'],
            'list' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'kinship'],
            'search' => ['fullName', 'cpf', 'phone', 'kinship'],
            'sorts' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'kinship', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'matriculas' => [
            'entity' => Enrollment::class,
            'title' => 'Matriculas',
            'description' => 'Controla a vinculacao do aluno com escola, etapa, turma, turno e status letivo.',
            'icon' => 'tabler:id-badge-2',
            'fields' => [
                ['property' => 'student', 'label' => 'Aluno', 'type' => 'entity', 'class' => Student::class, 'choice_label' => 'fullName', 'required' => true],
                ['property' => 'schoolYear', 'label' => 'Ano letivo', 'type' => 'integer', 'required' => true],
                ['property' => 'school', 'label' => 'Escola', 'type' => 'entity', 'class' => School::class, 'choice_label' => 'unitName', 'required' => true],
                ['property' => 'classGroup', 'label' => 'Turma', 'type' => 'entity', 'class' => ClassGroup::class, 'choice_label' => 'code', 'required' => true],
                ['property' => 'shift', 'label' => 'Turno', 'type' => 'entity', 'class' => Shift::class, 'choice_label' => 'name', 'required' => true],
                ['property' => 'status', 'label' => 'Situacao', 'type' => 'choice', 'required' => true, 'choices' => ['Ativa', 'Transferida', 'Concluida', 'Inativa']],
                ['property' => 'entryDate', 'label' => 'Data de ingresso', 'type' => 'date', 'required' => true],
            ],
            'dependencies' => ['Alunos', 'Escolas', 'Turmas', 'Calendario letivo'],
            'list' => ['display' => 'student.fullName', 'reference' => 'schoolYear', 'context' => 'school.unitName'],
            'search' => ['student.fullName', 'school.unitName', 'classGroup.code', 'shift.name', 'status'],
            'sorts' => ['display' => 'student.fullName', 'reference' => 'schoolYear', 'context' => 'school.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'escolas' => [
            'entity' => School::class,
            'title' => 'Escolas',
            'description' => 'Mantem as unidades escolares, seus codigos, enderecos e a capacidade operacional associada.',
            'icon' => 'tabler:building-community',
            'fields' => [
                ['property' => 'unitName', 'label' => 'Nome da unidade', 'type' => 'text', 'required' => true],
                ['property' => 'inepCode', 'label' => 'Codigo INEP', 'type' => 'text', 'required' => true],
                ['property' => 'address', 'label' => 'Endereco', 'type' => 'text', 'required' => false],
                ['property' => 'network', 'label' => 'Rede', 'type' => 'choice', 'required' => true, 'choices' => ['Municipal', 'Estadual', 'Federal', 'Conveniada']],
                ['property' => 'managerName', 'label' => 'Gestor responsavel', 'type' => 'text', 'required' => false],
                ['property' => 'geoReference', 'label' => 'Latitude e longitude', 'type' => 'text', 'required' => false],
            ],
            'dependencies' => ['Enderecos operacionais'],
            'list' => ['display' => 'unitName', 'reference' => 'inepCode', 'context' => 'network'],
            'search' => ['unitName', 'inepCode', 'address', 'network', 'managerName'],
            'sorts' => ['display' => 'unitName', 'reference' => 'inepCode', 'context' => 'network', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'turmas' => [
            'entity' => ClassGroup::class,
            'title' => 'Turmas',
            'description' => 'Organiza as turmas por serie, escola, ano letivo e capacidade para suportar roteirizacao e alocacao.',
            'icon' => 'tabler:users-group',
            'fields' => [
                ['property' => 'code', 'label' => 'Codigo da turma', 'type' => 'text', 'required' => true],
                ['property' => 'school', 'label' => 'Escola', 'type' => 'entity', 'class' => School::class, 'choice_label' => 'unitName', 'required' => true],
                ['property' => 'stage', 'label' => 'Serie ou etapa', 'type' => 'text', 'required' => true],
                ['property' => 'shift', 'label' => 'Turno', 'type' => 'entity', 'class' => Shift::class, 'choice_label' => 'name', 'required' => true],
                ['property' => 'capacity', 'label' => 'Capacidade', 'type' => 'integer', 'required' => true],
                ['property' => 'leadTeacher', 'label' => 'Professor regente', 'type' => 'text', 'required' => false],
            ],
            'dependencies' => ['Escolas', 'Turnos', 'Calendario letivo'],
            'list' => ['display' => 'code', 'reference' => 'stage', 'context' => 'school.unitName'],
            'search' => ['code', 'stage', 'school.unitName', 'shift.name', 'leadTeacher'],
            'sorts' => ['display' => 'code', 'reference' => 'stage', 'context' => 'school.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'turnos' => [
            'entity' => Shift::class,
            'title' => 'Turnos',
            'description' => 'Define janelas de entrada e saida para montar rotas escolares e controles de presenca.',
            'icon' => 'tabler:clock-hour-8',
            'fields' => [
                ['property' => 'name', 'label' => 'Nome do turno', 'type' => 'text', 'required' => true],
                ['property' => 'startTime', 'label' => 'Hora de entrada', 'type' => 'time', 'required' => true],
                ['property' => 'endTime', 'label' => 'Hora de saida', 'type' => 'time', 'required' => true],
                ['property' => 'toleranceMinutes', 'label' => 'Tolerancia', 'type' => 'integer', 'required' => false],
                ['property' => 'journeyType', 'label' => 'Tipo de jornada', 'type' => 'choice', 'required' => true, 'choices' => ['Integral', 'Parcial', 'Complementar']],
            ],
            'dependencies' => ['Calendario letivo'],
            'list' => ['display' => 'name', 'reference' => 'journeyType', 'context' => 'startTime'],
            'search' => ['name', 'journeyType', 'startTime', 'endTime'],
            'sorts' => ['display' => 'name', 'reference' => 'journeyType', 'context' => 'startTime', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'calendario-letivo' => [
            'entity' => AcademicCalendar::class,
            'title' => 'Calendario letivo',
            'description' => 'Define dias letivos, recessos, feriados e excecoes que impactam transporte e operacao escolar.',
            'icon' => 'tabler:calendar-event',
            'fields' => [
                ['property' => 'schoolYear', 'label' => 'Ano letivo', 'type' => 'integer', 'required' => true],
                ['property' => 'dayDate', 'label' => 'Data', 'type' => 'date', 'required' => true],
                ['property' => 'dayType', 'label' => 'Tipo do dia', 'type' => 'choice', 'required' => true, 'choices' => ['Letivo', 'Recesso', 'Feriado', 'Excecao']],
                ['property' => 'notes', 'label' => 'Observacao', 'type' => 'textarea', 'required' => false],
                ['property' => 'appliesNetworkWide', 'label' => 'Aplica em toda a rede', 'type' => 'boolean_choice', 'required' => true],
            ],
            'dependencies' => ['Escolas', 'Turnos'],
            'list' => ['display' => 'dayType', 'reference' => 'dayDate', 'context' => 'schoolYear'],
            'search' => ['dayType', 'notes'],
            'sorts' => ['display' => 'dayType', 'reference' => 'dayDate', 'context' => 'schoolYear', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'linhas-escolares' => [
            'entity' => SchoolLine::class,
            'title' => 'Linhas escolares',
            'description' => 'Estrutura as linhas e rotas do transporte escolar com referencia a escola, veiculo e equipe.',
            'icon' => 'tabler:route',
            'fields' => [
                ['property' => 'lineCode', 'label' => 'Codigo da linha', 'type' => 'text', 'required' => true],
                ['property' => 'description', 'label' => 'Descricao', 'type' => 'text', 'required' => true],
                ['property' => 'school', 'label' => 'Escola atendida', 'type' => 'entity', 'class' => School::class, 'choice_label' => 'unitName', 'required' => true],
                ['property' => 'defaultVehicle', 'label' => 'Veiculo padrao', 'type' => 'text', 'required' => false],
                ['property' => 'primaryDriver', 'label' => 'Motorista titular', 'type' => 'text', 'required' => false],
                ['property' => 'primaryMonitor', 'label' => 'Supervisor titular', 'type' => 'text', 'required' => false],
            ],
            'dependencies' => ['Veiculos', 'Motoristas', 'Supervisores', 'Escolas'],
            'list' => ['display' => 'description', 'reference' => 'lineCode', 'context' => 'school.unitName'],
            'search' => ['description', 'lineCode', 'school.unitName', 'defaultVehicle', 'primaryDriver', 'primaryMonitor'],
            'sorts' => ['display' => 'description', 'reference' => 'lineCode', 'context' => 'school.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'paradas-escolares' => [
            'entity' => SchoolStop::class,
            'title' => 'Paradas escolares',
            'description' => 'Mantem pontos de embarque e desembarque com geolocalizacao e regras de seguranca.',
            'icon' => 'tabler:map-pin',
            'fields' => [
                ['property' => 'name', 'label' => 'Nome da parada', 'type' => 'text', 'required' => true],
                ['property' => 'address', 'label' => 'Endereco', 'type' => 'text', 'required' => false],
                ['property' => 'geoReference', 'label' => 'Latitude e longitude', 'type' => 'text', 'required' => false],
                ['property' => 'boardingRule', 'label' => 'Regra de embarque', 'type' => 'textarea', 'required' => false],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativa', 'Em manutencao', 'Inativa']],
            ],
            'dependencies' => ['Linhas escolares', 'Enderecos operacionais'],
            'list' => ['display' => 'name', 'reference' => 'status', 'context' => 'address'],
            'search' => ['name', 'address', 'status', 'boardingRule'],
            'sorts' => ['display' => 'name', 'reference' => 'status', 'context' => 'address', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'vinculos-transporte' => [
            'entity' => TransportLink::class,
            'title' => 'Vinculos de transporte',
            'description' => 'Relaciona aluno, responsavel, linha, parada e condicoes especiais para a execucao da rota.',
            'icon' => 'tabler:link',
            'fields' => [
                ['property' => 'student', 'label' => 'Aluno', 'type' => 'entity', 'class' => Student::class, 'choice_label' => 'fullName', 'required' => true],
                ['property' => 'guardian', 'label' => 'Responsavel', 'type' => 'entity', 'class' => Guardian::class, 'choice_label' => 'fullName', 'required' => false],
                ['property' => 'line', 'label' => 'Linha', 'type' => 'entity', 'class' => SchoolLine::class, 'choice_label' => 'description', 'required' => true],
                ['property' => 'stop', 'label' => 'Parada', 'type' => 'entity', 'class' => SchoolStop::class, 'choice_label' => 'name', 'required' => true],
                ['property' => 'serviceType', 'label' => 'Tipo de atendimento', 'type' => 'choice', 'required' => true, 'choices' => ['Regular', 'Acessibilidade', 'Temporario', 'Prioritario']],
                ['property' => 'notes', 'label' => 'Observacoes', 'type' => 'textarea', 'required' => false],
            ],
            'dependencies' => ['Alunos', 'Responsaveis', 'Linhas escolares', 'Paradas escolares'],
            'list' => ['display' => 'student.fullName', 'reference' => 'serviceType', 'context' => 'line.description'],
            'search' => ['student.fullName', 'guardian.fullName', 'line.description', 'stop.name', 'serviceType', 'notes'],
            'sorts' => ['display' => 'student.fullName', 'reference' => 'serviceType', 'context' => 'line.description', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'solicitacoes' => [
            'entity' => TransportRequest::class,
            'title' => 'Solicitacoes de transporte',
            'description' => 'Centraliza pedidos, analises e aprovacoes para ingresso ou mudanca no transporte escolar.',
            'icon' => 'tabler:clipboard-text',
            'fields' => [
                ['property' => 'protocol', 'label' => 'Protocolo', 'type' => 'text', 'required' => true],
                ['property' => 'student', 'label' => 'Aluno', 'type' => 'entity', 'class' => Student::class, 'choice_label' => 'fullName', 'required' => true],
                ['property' => 'requester', 'label' => 'Solicitante', 'type' => 'text', 'required' => true],
                ['property' => 'requestType', 'label' => 'Tipo da solicitacao', 'type' => 'choice', 'required' => true, 'choices' => ['Inclusao', 'Alteracao de rota', 'Suspensao', 'Reativacao']],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Pendente', 'Em analise', 'Aprovada', 'Negada']],
                ['property' => 'analysisReason', 'label' => 'Motivo da analise', 'type' => 'textarea', 'required' => false],
            ],
            'dependencies' => ['Alunos', 'Responsaveis', 'Motivos de ocorrencia'],
            'list' => ['display' => 'protocol', 'reference' => 'status', 'context' => 'student.fullName'],
            'search' => ['protocol', 'student.fullName', 'requester', 'requestType', 'status', 'analysisReason'],
            'sorts' => ['display' => 'protocol', 'reference' => 'status', 'context' => 'student.fullName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    private const SHARED_REGISTRIES = [
        'veiculos' => [
            'entity' => Vehicle::class,
            'title' => 'Veiculos',
            'description' => 'Cadastro dos ativos de frota utilizados em educacao e nos demais modulos operacionais.',
            'icon' => 'tabler:bus',
            'fields' => [
                ['property' => 'plate', 'label' => 'Placa', 'type' => 'text', 'required' => true],
                ['property' => 'prefix', 'label' => 'Prefixo', 'type' => 'text', 'required' => false],
                ['property' => 'model', 'label' => 'Modelo', 'type' => 'text', 'required' => true],
                ['property' => 'vehicleType', 'label' => 'Tipo de veiculo', 'type' => 'choice', 'required' => false, 'choices' => ['Onibus', 'Micro-onibus', 'Van', 'Ambulancia', 'Utilitario', 'Automovel']],
                ['property' => 'capacity', 'label' => 'Capacidade', 'type' => 'integer', 'required' => true],
                ['property' => 'accessible', 'label' => 'Acessibilidade', 'type' => 'boolean_choice', 'required' => true],
                ['property' => 'requiredCnhCategory', 'label' => 'Categoria mínima de CNH', 'type' => 'choice', 'required' => false, 'choices' => ['A', 'B', 'C', 'D', 'E']],
                ['property' => 'assignedDepartment', 'label' => 'Lotacao', 'type' => 'text', 'required' => false],
                ['property' => 'garageLocation', 'label' => 'Garagem ou patio', 'type' => 'text', 'required' => false],
                ['property' => 'renavam', 'label' => 'RENAVAM', 'type' => 'text', 'required' => false],
                ['property' => 'crlvExpiryDate', 'label' => 'Validade do CRLV', 'type' => 'date', 'required' => false],
                ['property' => 'operator', 'label' => 'Operador ou prestador', 'type' => 'entity', 'class' => TransportOperator::class, 'choice_label' => 'companyName', 'required' => false],
                ['property' => 'operationalStatus', 'label' => 'Status operacional', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Disponivel', 'Em manutencao', 'Pendente de validacao', 'Inativo', 'Fora de operacao']],
            ],
            'dependencies' => ['Operadores e prestadores'],
            'list' => ['display' => 'plate', 'reference' => 'prefix', 'context' => 'model'],
            'search' => ['plate', 'prefix', 'model', 'vehicleType', 'assignedDepartment', 'garageLocation', 'renavam', 'operationalStatus', 'operator.companyName'],
            'sorts' => ['display' => 'plate', 'reference' => 'prefix', 'context' => 'model', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'motoristas' => [
            'entity' => Driver::class,
            'title' => 'Motoristas',
            'description' => 'Base unica de condutores vinculados a rotas, veiculos e jornadas operacionais.',
            'icon' => 'tabler:steering-wheel',
            'fields' => [
                ['property' => 'username', 'label' => 'Nome de usuario', 'type' => 'text', 'required' => false],
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'cpf', 'label' => 'CPF', 'type' => 'text', 'required' => true],
                ['property' => 'cnh', 'label' => 'CNH', 'type' => 'text', 'required' => true],
                ['property' => 'cnhExpiryDate', 'label' => 'Validade da CNH', 'type' => 'date', 'required' => true],
                ['property' => 'cnhCategory', 'label' => 'Categoria da CNH', 'type' => 'choice', 'required' => true, 'choices' => ['A', 'B', 'AB', 'C', 'AC', 'D', 'AD', 'E', 'AE']],
                ['property' => 'organization', 'label' => 'Organização', 'type' => 'entity', 'class' => Organization::class, 'choice_label' => 'name', 'active_field' => 'active', 'required' => true],
                ['property' => 'administrativeModule', 'label' => 'Módulo administrativo', 'type' => 'choice', 'required' => true, 'choices' => ['education', 'health']],
                ['property' => 'operator', 'label' => 'Operador', 'type' => 'text', 'required' => false],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Ferias', 'Licenca', 'Inativo']],
                ['property' => 'plainPassword', 'label' => 'Senha de acesso (minimo 8 caracteres)', 'type' => 'password', 'required' => false],
            ],
            'dependencies' => ['Operadores e prestadores'],
            'list' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'username'],
            'search' => ['fullName', 'username', 'cpf', 'cnh', 'cnhCategory', 'organization.name', 'administrativeModule', 'operator', 'status'],
            'sorts' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'username', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'monitores' => [
            'entity' => Supervisor::class,
            'title' => 'Supervisores',
            'description' => 'Cadastro de supervisores com conta de acesso vinculada; tambem recebe os cadastros aprovados pela central.',
            'icon' => 'tabler:user-heart',
            'fields' => [
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'cpf', 'label' => 'CPF', 'type' => 'text', 'required' => true],
                ['property' => 'phone', 'label' => 'Telefone', 'type' => 'text', 'required' => true],
                ['property' => 'username', 'label' => 'Nome de usuario', 'type' => 'text', 'required' => true],
                ['property' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true],
                ['property' => 'plainPassword', 'label' => 'Senha de acesso (minimo 8 caracteres)', 'type' => 'password', 'required' => false],
                ['property' => 'qualification', 'label' => 'Qualificacao', 'type' => 'text', 'required' => false],
                ['property' => 'operator', 'label' => 'Operador', 'type' => 'entity', 'class' => TransportOperator::class, 'choice_label' => 'companyName', 'required' => false],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Inativo']],
            ],
            'dependencies' => ['Operadores e prestadores'],
            'list' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'user.username'],
            'search' => ['fullName', 'cpf', 'phone', 'qualification', 'operator.companyName', 'user.username', 'user.email'],
            'sorts' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'user.username', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
            'roleFilter' => User::ROLE_SUPERVISOR,
        ],
        'gestores' => [
            'entity' => Supervisor::class,
            'title' => 'Gestores',
            'description' => 'Cadastro de gestores com conta de acesso vinculada ao Portal do Gestor; tambem recebe os cadastros aprovados pela central.',
            'icon' => 'tabler:user-check',
            'fields' => [
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'cpf', 'label' => 'CPF', 'type' => 'text', 'required' => true],
                ['property' => 'phone', 'label' => 'Telefone', 'type' => 'text', 'required' => true],
                ['property' => 'username', 'label' => 'Nome de usuario', 'type' => 'text', 'required' => true],
                ['property' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true],
                ['property' => 'plainPassword', 'label' => 'Senha de acesso (minimo 8 caracteres)', 'type' => 'password', 'required' => false],
                ['property' => 'qualification', 'label' => 'Funcao / Qualificacao', 'type' => 'text', 'required' => false],
                ['property' => 'operator', 'label' => 'Operador', 'type' => 'entity', 'class' => TransportOperator::class, 'choice_label' => 'companyName', 'required' => false],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Inativo']],
            ],
            'dependencies' => ['Operadores e prestadores'],
            'list' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'user.username'],
            'search' => ['fullName', 'cpf', 'phone', 'qualification', 'operator.companyName', 'user.username', 'user.email'],
            'sorts' => ['display' => 'fullName', 'reference' => 'cpf', 'context' => 'user.username', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
            'roleFilter' => User::ROLE_MANAGER,
        ],
        'dispositivos-edge' => [
            'title' => 'Dispositivos Edge',
            'description' => 'Registra unidades embarcadas, identidade do edge e parametros de sincronizacao com o Core.',
            'icon' => 'tabler:device-laptop',
            'fields' => ['Edge ID', 'Serial', 'Veiculo vinculado', 'Versao', 'Ultima sincronizacao', 'Status'],
            'dependencies' => ['Veiculos'],
        ],
        'garagens-patios' => [
            'title' => 'Garagens e patios',
            'description' => 'Mantem bases de apoio, garagens e locais de saida e retorno das frotas.',
            'icon' => 'tabler:building-warehouse',
            'fields' => ['Nome da base', 'Endereco', 'Responsavel', 'Capacidade de frota', 'Horario de operacao'],
            'dependencies' => ['Enderecos operacionais'],
        ],
        'operadores-prestadores' => [
            'entity' => TransportOperator::class,
            'title' => 'Operadores e prestadores',
            'description' => 'Centraliza empresas, cooperativas e equipes responsaveis pela execucao operacional.',
            'icon' => 'tabler:briefcase',
            'fields' => [
                ['property' => 'companyName', 'label' => 'Razao social', 'type' => 'text', 'required' => true],
                ['property' => 'cnpj', 'label' => 'CNPJ', 'type' => 'text', 'required' => true],
                ['property' => 'contact', 'label' => 'Contato', 'type' => 'text', 'required' => true],
                ['property' => 'contractType', 'label' => 'Tipo de contrato', 'type' => 'choice', 'required' => true, 'choices' => ['Empresa', 'Cooperativa', 'Prestador autonomo', 'Contrato temporario']],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Suspenso', 'Encerrado', 'Inativo']],
            ],
            'dependencies' => ['Garagens e patios'],
            'list' => ['display' => 'companyName', 'reference' => 'cnpj', 'context' => 'contractType'],
            'search' => ['companyName', 'cnpj', 'contact', 'contractType', 'status'],
            'sorts' => ['display' => 'companyName', 'reference' => 'cnpj', 'context' => 'contractType', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'usuarios-internos' => [
            'entity' => User::class,
            'title' => 'Usuarios internos',
            'description' => 'Cadastro dos usuarios com acesso ao backoffice, auditoria e operacao administrativa.',
            'icon' => 'tabler:user-shield',
            'fields' => [
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'username', 'label' => 'Nome de usuario', 'type' => 'text', 'required' => true],
                ['property' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true],
                ['property' => 'roles', 'label' => 'Perfil', 'type' => 'roles', 'required' => true, 'choices' => [
                    'Administrador' => User::ROLE_ADMIN,
                    'Gestor' => User::ROLE_MANAGER,
                    'Time Técnico Operacional' => User::ROLE_OPERATIONS_TECHNICIAN,
                    'Supervisor' => User::ROLE_SUPERVISOR,
                    'Usuario' => User::ROLE_USER,
                ]],
                ['property' => 'plainPassword', 'label' => 'Senha', 'type' => 'password', 'required' => false],
                ['property' => 'isActive', 'label' => 'Status', 'type' => 'boolean_choice', 'required' => true],
            ],
            'dependencies' => ['Perfis e permissoes'],
            'list' => ['display' => 'fullName', 'reference' => 'username', 'context' => 'email'],
            'search' => ['fullName', 'username', 'email'],
            'sorts' => ['display' => 'fullName', 'reference' => 'username', 'context' => 'email', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'perfis-permissoes' => [
            'title' => 'Perfis e permissoes',
            'description' => 'Estrutura de autorizacao do Core para limitar acesso a modulos, cadastros e acoes sensiveis.',
            'icon' => 'tabler:shield-check',
            'fields' => ['Nome do perfil', 'Escopo', 'Permissoes de leitura', 'Permissoes de escrita', 'Status'],
            'dependencies' => ['Usuarios internos'],
        ],
        'motivos-ocorrencia' => [
            'title' => 'Motivos de ocorrencia',
            'description' => 'Tabela padrao de justificativas, excecoes e classificacoes para eventos operacionais.',
            'icon' => 'tabler:alert-triangle',
            'fields' => ['Codigo', 'Descricao', 'Categoria', 'Modulo de aplicacao', 'Ativo'],
            'dependencies' => ['Usuarios internos'],
        ],
        'enderecos-operacionais' => [
            'title' => 'Enderecos operacionais',
            'description' => 'Base transversal de logradouros, bairros, referencias e geolocalizacao para uso em todos os modulos.',
            'icon' => 'tabler:map-search',
            'fields' => ['CEP', 'Logradouro', 'Numero', 'Bairro', 'Cidade', 'Latitude e longitude'],
            'dependencies' => [],
        ],
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    private const HEALTH_REGISTRIES = [
        'pacientes' => [
            'entity' => Patient::class,
            'title' => 'Pacientes',
            'description' => 'Cadastro de pacientes com identificacao, contatos e informacoes essenciais para o atendimento municipal.',
            'icon' => 'tabler:user-heart',
            'fields' => [
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'documentNumber', 'label' => 'CPF ou CNS', 'type' => 'text', 'required' => true],
                ['property' => 'birthDate', 'label' => 'Data de nascimento', 'type' => 'date', 'required' => true],
                ['property' => 'referenceUnit', 'label' => 'Unidade de referencia', 'type' => 'entity', 'class' => HealthUnit::class, 'choice_label' => 'unitName', 'required' => true],
                ['property' => 'primaryContact', 'label' => 'Contato principal', 'type' => 'text', 'required' => false],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Em atendimento', 'Alta', 'Inativo']],
            ],
            'dependencies' => ['Unidades de saude', 'Enderecos operacionais'],
            'list' => ['display' => 'fullName', 'reference' => 'documentNumber', 'context' => 'referenceUnit.unitName'],
            'search' => ['fullName', 'documentNumber', 'primaryContact', 'referenceUnit.unitName', 'status'],
            'sorts' => ['display' => 'fullName', 'reference' => 'documentNumber', 'context' => 'referenceUnit.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'profissionais-saude' => [
            'entity' => HealthProfessional::class,
            'title' => 'Profissionais de saude',
            'description' => 'Base de medicos, enfermeiros e equipes de apoio para agendas e execucao assistencial.',
            'icon' => 'tabler:stethoscope',
            'fields' => [
                ['property' => 'fullName', 'label' => 'Nome completo', 'type' => 'text', 'required' => true],
                ['property' => 'licenseNumber', 'label' => 'Registro profissional', 'type' => 'text', 'required' => true],
                ['property' => 'specialty', 'label' => 'Especialidade', 'type' => 'text', 'required' => true],
                ['property' => 'healthUnit', 'label' => 'Unidade', 'type' => 'entity', 'class' => HealthUnit::class, 'choice_label' => 'unitName', 'required' => true],
                ['property' => 'shiftSchedule', 'label' => 'Escala', 'type' => 'text', 'required' => false],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativo', 'Ferias', 'Licenca', 'Inativo']],
            ],
            'dependencies' => ['Unidades de saude'],
            'list' => ['display' => 'fullName', 'reference' => 'licenseNumber', 'context' => 'healthUnit.unitName'],
            'search' => ['fullName', 'licenseNumber', 'specialty', 'healthUnit.unitName', 'shiftSchedule', 'status'],
            'sorts' => ['display' => 'fullName', 'reference' => 'licenseNumber', 'context' => 'healthUnit.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'unidades-saude' => [
            'entity' => HealthUnit::class,
            'title' => 'Unidades de saude',
            'description' => 'Cadastro de UBS, hospitais e pontos de atendimento para vinculacao operacional e assistencial.',
            'icon' => 'tabler:building-hospital',
            'fields' => [
                ['property' => 'unitName', 'label' => 'Nome da unidade', 'type' => 'text', 'required' => true],
                ['property' => 'cnesCode', 'label' => 'CNES', 'type' => 'text', 'required' => true],
                ['property' => 'address', 'label' => 'Endereco', 'type' => 'text', 'required' => false],
                ['property' => 'managerName', 'label' => 'Gestor', 'type' => 'text', 'required' => false],
                ['property' => 'unitType', 'label' => 'Tipo da unidade', 'type' => 'choice', 'required' => true, 'choices' => ['UBS', 'Hospital', 'UPA', 'Clinica especializada', 'CAPS']],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Ativa', 'Parcial', 'Em manutencao', 'Inativa']],
            ],
            'dependencies' => ['Enderecos operacionais'],
            'list' => ['display' => 'unitName', 'reference' => 'cnesCode', 'context' => 'unitType'],
            'search' => ['unitName', 'cnesCode', 'address', 'managerName', 'unitType', 'status'],
            'sorts' => ['display' => 'unitName', 'reference' => 'cnesCode', 'context' => 'unitType', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'agendamentos' => [
            'entity' => Appointment::class,
            'title' => 'Agendamentos',
            'description' => 'Controle de consultas, retornos e prioridades para organizar fluxos de atendimento.',
            'icon' => 'tabler:calendar-time',
            'fields' => [
                ['property' => 'patient', 'label' => 'Paciente', 'type' => 'entity', 'class' => Patient::class, 'choice_label' => 'fullName', 'required' => true],
                ['property' => 'professional', 'label' => 'Profissional', 'type' => 'entity', 'class' => HealthProfessional::class, 'choice_label' => 'fullName', 'required' => true],
                ['property' => 'specialty', 'label' => 'Especialidade', 'type' => 'text', 'required' => true],
                ['property' => 'appointmentAt', 'label' => 'Data e horario', 'type' => 'datetime', 'required' => true],
                ['property' => 'appointmentType', 'label' => 'Tipo', 'type' => 'choice', 'required' => true, 'choices' => ['Consulta', 'Retorno', 'Exame', 'Procedimento']],
                ['property' => 'status', 'label' => 'Status', 'type' => 'choice', 'required' => true, 'choices' => ['Agendado', 'Confirmado', 'Realizado', 'Cancelado']],
            ],
            'dependencies' => ['Pacientes', 'Profissionais de saude', 'Unidades de saude'],
            'list' => ['display' => 'patient.fullName', 'reference' => 'appointmentType', 'context' => 'professional.healthUnit.unitName'],
            'search' => ['patient.fullName', 'professional.fullName', 'specialty', 'appointmentType', 'status', 'professional.healthUnit.unitName'],
            'sorts' => ['display' => 'patient.fullName', 'reference' => 'appointmentType', 'context' => 'professional.healthUnit.unitName', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
        'transporte-sanitario' => [
            'entity' => SanitaryTransport::class,
            'title' => 'Transporte sanitario',
            'description' => 'Vinculacao de pacientes, rotas e veiculos para deslocamentos assistenciais e regulados.',
            'icon' => 'tabler:ambulance',
            'fields' => [
                ['property' => 'patient', 'label' => 'Paciente', 'type' => 'entity', 'class' => Patient::class, 'choice_label' => 'fullName', 'required' => true],
                ['property' => 'origin', 'label' => 'Origem', 'type' => 'text', 'required' => true],
                ['property' => 'destination', 'label' => 'Destino', 'type' => 'text', 'required' => true],
                ['property' => 'transportDate', 'label' => 'Data', 'type' => 'date', 'required' => true],
                ['property' => 'vehicle', 'label' => 'Veiculo', 'type' => 'text', 'required' => false],
                ['property' => 'priority', 'label' => 'Prioridade', 'type' => 'choice', 'required' => true, 'choices' => ['Baixa', 'Media', 'Alta', 'Urgente']],
            ],
            'dependencies' => ['Pacientes', 'Veiculos', 'Motoristas', 'Motivos de ocorrencia'],
            'list' => ['display' => 'patient.fullName', 'reference' => 'priority', 'context' => 'destination'],
            'search' => ['patient.fullName', 'origin', 'destination', 'vehicle', 'priority'],
            'sorts' => ['display' => 'patient.fullName', 'reference' => 'priority', 'context' => 'destination', 'createdAt' => 'createdAt', 'updatedAt' => 'updatedAt'],
        ],
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function education(): array
    {
        return $this->normalize(self::EDUCATION_REGISTRIES);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function shared(): array
    {
        return $this->normalize(self::SHARED_REGISTRIES);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function health(): array
    {
        return $this->normalize(self::HEALTH_REGISTRIES);
    }

    /**
     * @return array<string, mixed>
     */
    public function educationRegistry(string $slug): array
    {
        return $this->registry(self::EDUCATION_REGISTRIES, $slug);
    }

    /**
     * @return array<string, mixed>
     */
    public function sharedRegistry(string $slug): array
    {
        return $this->registry(self::SHARED_REGISTRIES, $slug);
    }

    /**
     * @return array<string, mixed>
     */
    public function healthRegistry(string $slug): array
    {
        return $this->registry(self::HEALTH_REGISTRIES, $slug);
    }

    /**
     * @param array<string, mixed> $registry
     * @param array<string, mixed> $data
     *
     * @return array{displayName:string, reference:string, context:string, searchTerms:string}
     */
    public function summarize(array $registry, array $data): array
    {
        /** @var array<string, string> $summary */
        $summary = $registry['summary'] ?? [];

        $display = $this->stringValue($data[$summary['display'] ?? ''] ?? null);
        $reference = $this->stringValue($data[$summary['reference'] ?? ''] ?? null);
        $context = $this->stringValue($data[$summary['context'] ?? ''] ?? null);

        $searchParts = [];
        foreach ($data as $value) {
            $stringValue = $this->stringValue($value);
            if ('' !== $stringValue) {
                $searchParts[] = $stringValue;
            }
        }

        if ('' === $display && [] !== $searchParts) {
            $display = $searchParts[0];
        }

        return [
            'displayName' => $display,
            'reference' => $reference,
            'context' => $context,
            'searchTerms' => implode(' ', array_unique($searchParts)),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $registries
     *
     * @return array<string, mixed>
     */
    private function registry(array $registries, string $slug): array
    {
        if (!isset($registries[$slug])) {
            throw new \InvalidArgumentException(\sprintf('Cadastro "%s" nao encontrado.', $slug));
        }

        return ['slug' => $slug] + $registries[$slug];
    }

    /**
     * @param array<string, array<string, mixed>> $registries
     *
     * @return array<int, array<string, mixed>>
     */
    private function normalize(array $registries): array
    {
        $items = [];

        foreach ($registries as $slug => $registry) {
            $items[] = ['slug' => $slug] + $registry;
        }

        return $items;
    }

    private function stringValue(mixed $value): string
    {
        if (null === $value) {
            return '';
        }

        if (\is_scalar($value)) {
            return trim((string) $value);
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }

        return '';
    }
}
