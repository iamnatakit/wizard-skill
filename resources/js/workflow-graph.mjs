// Client checks complement server DAG validation; never treated as authorization.
export function canConnect(graph, from, to) {
    if (from === to || !graph.nodes.some(n => n.id === from) || !graph.nodes.some(n => n.id === to) || graph.edges.length >= 28 || graph.edges.some(e => e.from === from && e.to === to)) return false;
    const pending = [to], visited = new Set();
    while (pending.length) {
        const node = pending.pop();
        if (node === from) return false;
        if (visited.has(node)) continue;
        visited.add(node);
        pending.push(...graph.edges.filter(e => e.from === node).map(e => e.to));
    }
    return true;
}
