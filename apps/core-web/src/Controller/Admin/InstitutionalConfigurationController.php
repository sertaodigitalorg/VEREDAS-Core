<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\InstitutionalConfigurationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/settings/institutional')]
#[IsGranted(User::ROLE_ADMIN)]
final class InstitutionalConfigurationController extends AbstractController
{
    /** @var list<string> */
    private const BRAZIL_TIMEZONES = [
        'America/Noronha',
        'America/Belem',
        'America/Fortaleza',
        'America/Recife',
        'America/Araguaina',
        'America/Maceio',
        'America/Bahia',
        'America/Sao_Paulo',
        'America/Campo_Grande',
        'America/Cuiaba',
        'America/Santarem',
        'America/Porto_Velho',
        'America/Boa_Vista',
        'America/Manaus',
        'America/Eirunepe',
        'America/Rio_Branco',
    ];

    #[Route('', name: 'admin_institutional_settings', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        InstitutionalConfigurationManager $manager,
    ): Response {
        $config = $manager->getOrDefault();
        $errors = [];
        $formData = [
            'municipalityName' => $config->getMunicipalityName(),
            'stateCode' => $config->getStateCode(),
            'ibgeCode' => $config->getIbgeCode() ?? '',
            'cnpj' => $config->getCnpj() ?? '',
            'timezone' => $config->getTimezone(),
            'supportEmail' => $config->getSupportEmail() ?? '',
            'supportPhone' => $config->getSupportPhone() ?? '',
        ];

        if ($request->isMethod('POST')) {
            $token = (string) $request->request->get('token', '');
            if (!$this->isCsrfTokenValid('institutional_settings', $token)) {
                $this->addFlash('danger', 'Token de seguranca invalido.');

                return $this->redirectToRoute('admin_institutional_settings', [], Response::HTTP_SEE_OTHER);
            }

            $formData = [
                'municipalityName' => (string) $request->request->get('municipalityName', ''),
                'stateCode' => (string) $request->request->get('stateCode', ''),
                'ibgeCode' => (string) $request->request->get('ibgeCode', ''),
                'cnpj' => (string) $request->request->get('cnpj', ''),
                'timezone' => (string) $request->request->get('timezone', ''),
                'supportEmail' => (string) $request->request->get('supportEmail', ''),
                'supportPhone' => (string) $request->request->get('supportPhone', ''),
            ];

            $errors = $manager->updateFromArray($formData);
            if ([] === $errors) {
                $this->addFlash('success', 'Configuracao institucional municipal salva com sucesso.');

                return $this->redirectToRoute('admin_institutional_settings', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/settings/institutional.html.twig', [
            'config' => $config,
            'formData' => $formData,
            'timezones' => self::BRAZIL_TIMEZONES,
            'errors' => $errors,
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
