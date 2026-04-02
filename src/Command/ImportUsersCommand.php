<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Box\Spout\Common\Exception\IOException;
use Box\Spout\Common\Exception\UnsupportedTypeException;
use Box\Spout\Reader\Common\Creator\ReaderEntityFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:import-users',
    description: 'Import users from CSV file',
)]
class ImportUsersCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(EntityManagerInterface $entityManager, LoggerInterface $logger)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    protected function configure(): void
    {
        $this
            ->addArgument('filename', InputArgument::OPTIONAL, 'CSV filename (default: users.csv)', 'users.csv')
            ->addOption('path', null, InputOption::VALUE_OPTIONAL, 'Path to files directory', 'files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $filename = $input->getArgument('filename');
        $path = $input->getOption('path');
        $projectDir = $this->getApplication()->getKernel()->getProjectDir();
        $filePath = $projectDir . '/' . $path . '/' . $filename;

        $io->title('Importing users from CSV');

        if (!file_exists($filePath)) {
            $io->error("File not found: {$filePath}");
            return Command::FAILURE;
        }

        $reader = ReaderEntityFactory::createCSVReader();
        
        try {
            $reader->open($filePath);
        } catch (UnsupportedTypeException|IOException $e) {
            $io->error("Cannot open file: " . $e->getMessage());
            return Command::FAILURE;
        }

        $validCount = 0;
        $invalidCount = 0;
        $rowNumber = 0;
        $errors = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rowNumber++;
                
                // Skip header row
                if ($rowNumber === 1) {
                    continue;
                }

                $cells = $row->toArray();
                
                // Expecting: lastName, firstName, age, email, status
                if (count($cells) < 5) {
                    $errors[] = "Row {$rowNumber}: Not enough columns";
                    $invalidCount++;
                    $this->logger->warning("Row {$rowNumber}: Not enough columns", ['cells' => $cells]);
                    continue;
                }

                $lastName = trim($cells[0] ?? '');
                $firstName = trim($cells[1] ?? '');
                $age = trim($cells[2] ?? '');
                $email = trim($cells[3] ?? '');
                $status = trim($cells[4] ?? '');

                // Validate email
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Row {$rowNumber}: Invalid email '{$email}'";
                    $invalidCount++;
                    $this->logger->warning("Row {$rowNumber}: Invalid email", ['email' => $email]);
                    continue;
                }

                // Validate status
                if (!in_array($status, ['Активен', 'Не активен'])) {
                    $errors[] = "Row {$rowNumber}: Invalid status '{$status}' (expected: Активен or Не активен)";
                    $invalidCount++;
                    $this->logger->warning("Row {$rowNumber}: Invalid status", ['status' => $status]);
                    continue;
                }

                // Validate age is integer
                if (!is_numeric($age) || (int)$age < 0) {
                    $errors[] = "Row {$rowNumber}: Invalid age '{$age}'";
                    $invalidCount++;
                    $this->logger->warning("Row {$rowNumber}: Invalid age", ['age' => $age]);
                    continue;
                }

                // Create and save user
                $user = new User();
                $user->setLastName($lastName);
                $user->setFirstName($firstName);
                $user->setAge((int)$age);
                $user->setEmail($email);
                $user->setStatus($status);

                $this->entityManager->persist($user);
                $validCount++;

                // Show progress
                if ($validCount % 10 === 0) {
                    $io->text("Processed {$validCount} valid records...");
                }
            }
        }

        $reader->close();

        try {
            $this->entityManager->flush();
            $io->success("Import completed! {$validCount} users imported, {$invalidCount} failed.");
        } catch (\Exception $e) {
            $io->error("Database error: " . $e->getMessage());
            $this->logger->error("Database error during import", ['error' => $e->getMessage()]);
            return Command::FAILURE;
        }

        if (!empty($errors)) {
            $io->warning("Errors encountered:");
            foreach (array_slice($errors, 0, 10) as $error) {
                $io->text("  - {$error}");
            }
            if (count($errors) > 10) {
                $io->text("  ... and " . (count($errors) - 10) . " more errors");
            }
            
            // Log all errors
            foreach ($errors as $error) {
                $this->logger->error($error);
            }
        }

        return Command::SUCCESS;
    }
}
