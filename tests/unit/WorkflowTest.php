<?php
/**
 * Unit tests for WorkflowRunner interpolation + WorkflowEngine conditions.
 *
 * @package AIBAWP\Tests\Unit
 */

declare(strict_types=1);

namespace AIBAWP\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Standalone test of the interpolation logic extracted from WorkflowRunner.
 * We replicate the private method here to test it in isolation.
 */
class WorkflowInterpolationTest extends TestCase {

    /** Mirrors WorkflowRunner::interpolate() */
    private function interpolate( array $config, array $context ): array {
        array_walk_recursive( $config, function ( &$value ) use ( $context ): void {
            if ( ! is_string( $value ) ) {
                return;
            }
            $value = preg_replace_callback(
                '/\{\{([a-zA-Z0-9_]+)\}\}/',
                function ( $matches ) use ( $context ) {
                    $key = $matches[1];
                    return isset( $context[ $key ] ) ? (string) $context[ $key ] : $matches[0];
                },
                $value
            ) ?? $value;
        } );

        return $config;
    }

    public function test_interpolates_simple_variable(): void {
        $config  = [ 'to' => '{{email}}', 'subject' => 'Hello {{name}}!' ];
        $context = [ 'email' => 'test@example.com', 'name' => 'Abdullah' ];
        $result  = $this->interpolate( $config, $context );

        $this->assertSame( 'test@example.com', $result['to'] );
        $this->assertSame( 'Hello Abdullah!', $result['subject'] );
    }

    public function test_leaves_unknown_variable_unchanged(): void {
        $config  = [ 'body' => 'Order {{order_id}} confirmed' ];
        $context = [];
        $result  = $this->interpolate( $config, $context );

        $this->assertSame( 'Order {{order_id}} confirmed', $result['body'] );
    }

    public function test_interpolates_nested_array(): void {
        $config  = [ 'headers' => [ 'From' => '{{from_email}}' ] ];
        $context = [ 'from_email' => 'noreply@shop.com' ];
        $result  = $this->interpolate( $config, $context );

        $this->assertSame( 'noreply@shop.com', $result['headers']['From'] );
    }

    public function test_does_not_modify_non_string_values(): void {
        $config  = [ 'amount' => 99, 'active' => true, 'data' => null ];
        $context = [];
        $result  = $this->interpolate( $config, $context );

        $this->assertSame( 99, $result['amount'] );
        $this->assertTrue( $result['active'] );
        $this->assertNull( $result['data'] );
    }

    public function test_multiple_variables_in_one_string(): void {
        $config  = [ 'msg' => 'Hi {{first_name}} {{last_name}}, your order #{{order_id}} is ready.' ];
        $context = [ 'first_name' => 'Muhammad', 'last_name' => 'Abdullah', 'order_id' => '12345' ];
        $result  = $this->interpolate( $config, $context );

        $this->assertSame( 'Hi Muhammad Abdullah, your order #12345 is ready.', $result['msg'] );
    }
}

/**
 * Test the condition evaluation logic extracted from WorkflowEngine.
 */
class WorkflowConditionTest extends TestCase {

    /** Mirrors WorkflowEngine::evaluate_conditions() */
    private function evaluate( array $conditions, array $data ): bool {
        if ( empty( $conditions ) ) {
            return true;
        }

        foreach ( $conditions as $condition ) {
            $field    = $condition['field']    ?? '';
            $operator = $condition['operator'] ?? 'equals';
            $value    = $condition['value']    ?? '';
            $actual   = $data[ $field ] ?? null;

            $pass = match ( $operator ) {
                'equals'       => (string) $actual === (string) $value,
                'not_equals'   => (string) $actual !== (string) $value,
                'contains'     => str_contains( (string) $actual, (string) $value ),
                'not_contains' => ! str_contains( (string) $actual, (string) $value ),
                'greater_than' => (float) $actual > (float) $value,
                'less_than'    => (float) $actual < (float) $value,
                'in'           => in_array( $actual, (array) $value, true ),
                'not_in'       => ! in_array( $actual, (array) $value, true ),
                'is_empty'     => empty( $actual ),
                'is_not_empty' => ! empty( $actual ),
                default        => true,
            };

            if ( ! $pass ) {
                return false;
            }
        }

        return true;
    }

    public function test_empty_conditions_always_pass(): void {
        $this->assertTrue( $this->evaluate( [], [ 'anything' => 'value' ] ) );
    }

    public function test_equals_condition_passes(): void {
        $this->assertTrue( $this->evaluate(
            [ [ 'field' => 'status', 'operator' => 'equals', 'value' => 'completed' ] ],
            [ 'status' => 'completed' ]
        ) );
    }

    public function test_equals_condition_fails(): void {
        $this->assertFalse( $this->evaluate(
            [ [ 'field' => 'status', 'operator' => 'equals', 'value' => 'completed' ] ],
            [ 'status' => 'pending' ]
        ) );
    }

    public function test_greater_than_condition(): void {
        $this->assertTrue( $this->evaluate(
            [ [ 'field' => 'total', 'operator' => 'greater_than', 'value' => '50' ] ],
            [ 'total' => 99.99 ]
        ) );

        $this->assertFalse( $this->evaluate(
            [ [ 'field' => 'total', 'operator' => 'greater_than', 'value' => '100' ] ],
            [ 'total' => 50.0 ]
        ) );
    }

    public function test_contains_condition(): void {
        $this->assertTrue( $this->evaluate(
            [ [ 'field' => 'email', 'operator' => 'contains', 'value' => 'gmail' ] ],
            [ 'email' => 'user@gmail.com' ]
        ) );
    }

    public function test_is_not_empty_condition(): void {
        $this->assertTrue( $this->evaluate(
            [ [ 'field' => 'name', 'operator' => 'is_not_empty', 'value' => '' ] ],
            [ 'name' => 'Abdullah' ]
        ) );

        $this->assertFalse( $this->evaluate(
            [ [ 'field' => 'name', 'operator' => 'is_not_empty', 'value' => '' ] ],
            [ 'name' => '' ]
        ) );
    }

    public function test_in_operator(): void {
        $this->assertTrue( $this->evaluate(
            [ [ 'field' => 'post_type', 'operator' => 'in', 'value' => [ 'post', 'product' ] ] ],
            [ 'post_type' => 'post' ]
        ) );

        $this->assertFalse( $this->evaluate(
            [ [ 'field' => 'post_type', 'operator' => 'in', 'value' => [ 'post', 'product' ] ] ],
            [ 'post_type' => 'page' ]
        ) );
    }

    public function test_multiple_conditions_all_must_pass(): void {
        $conditions = [
            [ 'field' => 'status', 'operator' => 'equals',       'value' => 'completed' ],
            [ 'field' => 'total',  'operator' => 'greater_than',  'value' => '100'       ],
        ];

        // Both pass.
        $this->assertTrue( $this->evaluate( $conditions, [ 'status' => 'completed', 'total' => 150 ] ) );

        // First passes, second fails.
        $this->assertFalse( $this->evaluate( $conditions, [ 'status' => 'completed', 'total' => 50 ] ) );

        // First fails, second passes.
        $this->assertFalse( $this->evaluate( $conditions, [ 'status' => 'pending', 'total' => 150 ] ) );
    }
}
