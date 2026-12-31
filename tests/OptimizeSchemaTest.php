<?php

namespace think\tests;

use Mockery as m;
use PHPUnit\Framework\TestCase;
use think\App;
use think\console\command\optimize\Schema;
use think\console\Input;
use think\console\Output;
use think\Db;
use think\db\PDOConnection;

/**
 * @internal
 *
 * @coversNothing
 */
class OptimizeSchemaTest extends TestCase
{
    protected function tearDown(): void
    {
        m::close();
    }

    /**
     * @dataProvider tableOptionProvider
     */
    public function testTableOptionUsesProvidedTableName(array $argv, string $expectedTable): void
    {
        $connection = m::mock(PDOConnection::class);
        $connection->shouldReceive('getConfig')->once()->with('database')->andReturn('shop');
        $connection->shouldReceive('getSchemaInfo')->once()->with($expectedTable, true)->andReturn([]);

        $db = m::mock(Db::class);
        $db->shouldReceive('connect')->once()->with(null)->andReturn($connection);

        $app = new App();
        $app->instance('db', $db);

        $command = new Schema();
        $command->setApp($app);

        $output = new Output('buffer');
        $status = $command->run(new Input($argv), $output);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('Succeed!', $output->fetch());
    }

    public function tableOptionProvider(): array
    {
        return [
            'separate value' => [['--table', 'users'], 'shop.users'],
            'equals value'   => [['--table=users'], 'shop.users'],
        ];
    }
}
