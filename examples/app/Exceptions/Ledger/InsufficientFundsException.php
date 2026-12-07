<?php

namespace App\Exceptions\Ledger;

use RuntimeException;

/**
 * Недостаточно средств на счёте (с учётом кредитного лимита) для проведения операции.
 */
class InsufficientFundsException extends RuntimeException {}
