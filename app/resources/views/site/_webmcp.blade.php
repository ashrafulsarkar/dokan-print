{{-- WebMCP: agents inside the visitor's browser get the same read-only tools as /mcp. --}}
<script>
    (function () {
        const context = navigator.modelContext ?? document.modelContext;
        if (!context?.registerTool) return;

        @json($webMcpTools).forEach((tool) => {
            try {
                context.registerTool({
                    ...tool,
                    async execute(args) {
                        const response = await fetch(@json(route('mcp', absolute: false)), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                            body: JSON.stringify({
                                jsonrpc: '2.0',
                                id: 1,
                                method: 'tools/call',
                                params: { name: tool.name, arguments: args ?? {} },
                            }),
                        });
                        const { result, error } = await response.json();
                        if (error) throw new Error(error.message);

                        return result;
                    },
                });
            } catch (e) {
                console.warn('WebMCP', tool.name, e);
            }
        });
    })();
</script>
