import { test } from 'node:test';
import assert from 'node:assert/strict';
import { canConnect } from '../../resources/js/workflow-graph.mjs';
const graph={nodes:[{id:'a'},{id:'b'},{id:'c'}],edges:[{from:'a',to:'b'},{from:'b',to:'c'}]};
test('workflow DAG editor accepts a new acyclic link and rejects cycle',()=>{
    assert.equal(canConnect(graph,'a','c'),true);
    assert.equal(canConnect(graph,'c','a'),false);
});
test('workflow DAG editor rejects duplicate, self and missing nodes',()=>{
    assert.equal(canConnect(graph,'a','b'),false);
    assert.equal(canConnect(graph,'a','a'),false);
    assert.equal(canConnect(graph,'a','missing'),false);
});
