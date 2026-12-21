<?php

namespace App\Controller;

use App\Api\BookIdTransformer;
use App\Api\MapJsonPayload;
use App\Api\Paginated;
use App\Dto\LoanFilter;
use App\Dto\LoanInput;
use App\Dto\LoanView;
use App\Entity\Borrower;
use App\Entity\Loan;
use App\Library\LoanService;
use App\Repository\LoanRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/loans', requirements: ['id' => '\d+'])]
final class LoanController extends AbstractController
{
    #[Route('', name: 'api_loans_list', methods: ['GET'])]
    public function list(
        LoanRepository $loans,
        Paginated $paginated,
        // Comme pour les livres : un statut inconnu est ignoré ; une limite hors bornes reste une 400.
        #[MapQueryString(
            serializationContext: ['skip_invalid_attributes' => true],
            validationFailedStatusCode: Response::HTTP_BAD_REQUEST,
        )] LoanFilter $filter = new LoanFilter(),
    ): JsonResponse {
        // Une seule heure pour le filtre et pour le statut de chaque emprunt.
        $now = new DatePoint();
        $routeParams = null === $filter->status ? [] : ['status' => $filter->status->value];

        return $paginated->response(
            $loans->paginate($filter, $now),
            $filter,
            'api_loans_list',
            $routeParams,
            [],
            static fn (Loan $loan): LoanView => LoanView::from($loan, $now),
        );
    }

    #[Route('', name: 'api_loans_create', methods: ['POST'])]
    public function create(
        #[MapJsonPayload] LoanInput $input,
        BookIdTransformer $bookId,
        ObjectMapperInterface $mapper,
        LoanService $loanService,
    ): JsonResponse {
        // L'emprunteur imbriqué : l'ObjectMapper le crée grâce au #[Map(target: Borrower::class)] de BorrowerInput.
        $borrower = $mapper->map($input->borrower);
        \assert($borrower instanceof Borrower);
        // Le constructeur de Loan reçoit le livre, l'emprunteur et l'heure : c'est LoanService qui l'appelle, sous verrou.
        $loan = $loanService->borrow($bookId($input->bookId, $input, null), $borrower);

        return $this->json(LoanView::from($loan, new DatePoint()), Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_loans_show', ['id' => $loan->getId()]),
        ]);
    }

    #[Route('/{id}', name: 'api_loans_show', methods: ['GET'])]
    public function show(#[MapEntity(message: 'Emprunt introuvable.')] Loan $loan): JsonResponse
    {
        return $this->json(LoanView::from($loan, new DatePoint()));
    }

    #[Route('/{id}/return', name: 'api_loans_return', methods: ['POST'])]
    public function giveBack(
        #[MapEntity(message: 'Emprunt introuvable.')] Loan $loan,
        LoanService $loanService,
    ): JsonResponse {
        $loanService->giveBack($loan);

        return $this->json(LoanView::from($loan, new DatePoint()));
    }
}
