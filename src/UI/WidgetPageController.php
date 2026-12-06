<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Page\PageBuilder;
use Middag\WordPress\Http\Controller\AbstractWpController;
use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Domain\Widget\WidgetData;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;
use Middag\WpBoilerplate\UI\Dto\StoreWidgetInput;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin page controller for the Inertia/React surface.
 *
 * Builds the page server-side with the middag-io/ui PageBuilder — PHP owns the
 * PageContract structure, which the React <ContractPage> renders as-is (single
 * contract path; no contractKey/contractData split, no legacy branch). This is
 * the decision to exercise the UI pillar in PHP rather than leaving it purely
 * transitive.
 *
 * Dispatched by the admin route registrar through the plugin's HTTP kernel:
 * GET '/' renders the list, POST '/widgets' creates one. The kernel's access
 * gate requires a logged-in user holding the plugin capability (the
 * `widgets.manage` key of the kernel's capability map) and verifies the
 * component nonce (sent as `X-WP-Nonce` by the SPA) before a POST reaches
 * this class, so the actions carry no access or CSRF code of their own.
 */
#[Auth(capabilities: [Kernel::MANAGE_KEY])]
final class WidgetPageController extends AbstractWpController
{
    /**
     * Column defs matching the react lib's DenseTableColumnDef (key/label +
     * cell variant). 'badge'/'timestamp' pick the built-in cell renderers.
     *
     * @var list<array<string, string>>
     */
    private const array COLUMNS = [
        ['key' => 'name', 'label' => 'Name', 'variant' => 'text'],
        ['key' => 'status', 'label' => 'Status', 'variant' => 'badge'],
        ['key' => 'created_at', 'label' => 'Created', 'variant' => 'timestamp', 'timestampFormat' => 'datetime'],
    ];

    public function __construct(
        private readonly WidgetService $widgets,
    ) {}

    #[Route('/', name: 'widget_index', methods: ['GET'])]
    public function index(): Response
    {
        $rows = array_map(
            static fn (Widget $widget): array => [
                'name' => $widget->name(),
                'status' => $widget->status()->value,
                'created_at' => $widget->createdAt(),
            ],
            $this->widgets->listActive(),
        );

        // Emit the FULL DenseTableBlockData the react block expects (columns +
        // rows + pagination + sort + filters). Single-page static data — a real
        // plugin would honour the Inertia partial-reload params for server-side
        // sort/filter/paginate.
        $count = count($rows);
        $block = BlockBuilder::denseTable('widgets', self::COLUMNS, $rows, [
            'pagination' => ['page' => 1, 'perPage' => max(1, $count), 'total' => $count, 'lastPage' => 1],
            'sort' => ['column' => 'created_at', 'direction' => 'desc'],
            'filters' => ['available' => [], 'applied' => (object) []],
        ]);

        $contract = PageBuilder::page('widget.index')
            ->title('Widgets')
            ->shell('immersive')
            ->layout('stack')
            ->region('content', [$block])
            ->build()
        ;

        return $this->render('Widgets/Index', ['contract' => $contract]);
    }

    #[Route('/widgets', name: 'widget_store', methods: ['POST'])]
    public function store(#[MapRequestPayload] StoreWidgetInput $input): RedirectResponse
    {
        $this->widgets->create(new WidgetData(sanitize_text_field($input->name), WidgetStatus::Active));

        // The router generates the route path; the admin page carries it in
        // its `route` argument. 303 so the Inertia client re-GETs the list.
        return $this->redirect(
            admin_url('admin.php?page=' . Kernel::COMPONENT . '&route=' . rawurlencode($this->generateUrl('widget_index'))),
            Response::HTTP_SEE_OTHER,
        );
    }
}
