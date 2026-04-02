<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:search-users',
    description: 'Search users by email domain and/or status',
)]
class SearchUsersCommand extends Command
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_OPTIONAL, 'Filter by email domain (e.g., gmail.com)')
            ->addOption('active', null, InputOption::VALUE_OPTIONAL, 'Filter by status: 1 for active, 0 for inactive');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $emailFilter = $input->getOption('email');
        $activeFilter = $input->getOption('active');

        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);

        // Build query with QueryBuilder
        $qb = $userRepository->createQueryBuilder('u');

        // Apply email filter (search by domain)
        if ($emailFilter) {
            $qb->andWhere('u.email LIKE :email')
               ->setParameter('email', '%' . $emailFilter);
        }

        // Apply active filter
        if ($activeFilter !== null) {
            $status = $activeFilter == 1 ? 'Активен' : 'Не активен';
            $qb->andWhere('u.status = :status')
               ->setParameter('status', $status);
        }

        $users = $qb->getQuery()->getResult();

        if (empty($users)) {
            $io->warning('No users found matching the criteria.');
            return Command::SUCCESS;
        }

        // Display results in a table
        $tableRows = [];
        foreach ($users as $user) {
            $tableRows[] = [
                $user->getId(),
                $user->getLastName(),
                $user->getFirstName(),
                $user->getAge(),
                $user->getEmail(),
                $user->getStatus(),
            ];
        }

        $io->title('Search Results');
        $io->table(
            ['ID', 'Last Name', 'First Name', 'Age', 'Email', 'Status'],
            $tableRows
        );

        $io->success('Found ' . count($users) . ' user(s).');

        return Command::SUCCESS;
    }
}
