<?php
/**
 * Loan restructuring Official Receipt — schema only.
 *
 * This file does not connect to a database and does not run the statements.
 * Apply the SQL below yourself on a copy of the database. Do not point it at production.
 *
 * The application also adds the same columns on first use
 * (Cash_receipt_model::ensure_received_from_columns and
 * Loan_model::ensure_release_workflow_columns). Skip a statement if that column
 * is already present.
 *
 * received_from_type already exists. The new value is the string loan_restructure.
 * Numbering stays the existing CR-##### series. There is no new document sequence.
 */

$sql = <<<'SQL'
ALTER TABLE `cash_receipts`
    ADD COLUMN `loan_release_lid` VARCHAR(50) NULL DEFAULT NULL;

ALTER TABLE `loan_contract_disburse`
    ADD COLUMN `cash_receipt_id` INT NULL DEFAULT NULL;
SQL;

echo $sql, PHP_EOL;
exit(0);
