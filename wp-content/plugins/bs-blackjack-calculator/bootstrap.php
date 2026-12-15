<?php
/**
 * Plugin bootstrap: loads the classes and starts the controller.
 *
 * @package BlazingSun\BlackjackCalculator
 */

declare(strict_types=1);

use BlazingSun\BlackjackCalculator\Controller\BlockController;
use BlazingSun\BlackjackCalculator\Service\CalculatorService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

( new BlockController( new CalculatorService(), __DIR__ . '/bs-blackjack-calculator.php' ) )->register();
