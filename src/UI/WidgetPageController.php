<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI;

use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Page\PageBuilder;
use Middag\WordPress\Http\Controller\AbstractWpController;
use Middag\WpBoilerplate\Domain\Widget\Enum\WidgetStatus;
use Middag\WpBoilerplate\Domain\Widget\Widget;
use Middag\WpBoilerplate\Domain\Widget\WidgetData;
use Middag\WpBoilerplate\Domain\Widget\WidgetService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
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
 * Dispatched by the AdminRouteRegistrar through the WpHttpKernel: GET '/'
 * renders the list, POST '/widgets' creates one. The registrar verifies the
 * component nonce (sent as `X-WP-Nonce` by the SPA) before a POST reaches this
 * class, so the action carries no CSRF code of its own.
 */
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

        // render() writes the Inertia response itself; the empty Response only
        // hands control back to the registrar, which emits no body for it.
        $this->render('Widgets/Index', ['contract' => $contract]);

        return new Response();
    }

    #[Route('/widgets', name: 'widget_store', methods: ['POST'])]
    public function store(): RedirectResponse
    {
        $raw = $this->request?->request->get('name', '');
        $name = sanitize_text_field(is_string($raw) ? $raw : '');

        if ($name !== '') {
            $this->widgets->create(new WidgetData($name, WidgetStatus::Active));
        }

        // 303 so the Inertia client re-GETs the list after the POST.
        return $this->redirect(admin_url('admin.php?page=middag-boilerplate'), Response::HTTP_SEE_OTHER);
    }
}
